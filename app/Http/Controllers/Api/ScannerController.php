<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\ScanLog;
use App\Models\ScannerDevice;
use App\Models\Student;
use App\Models\StudentScan;
use App\Notifications\LearnerScanned;
use App\Support\Audit;
use App\Support\AttendanceRecorder;
use App\Support\EmployeeQr;
use App\Support\LearnerScanRecorder;
use App\Support\StudentQr;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

use function Illuminate\Support\defer;

/**
 * JSON API for the SMNHS QR scanner app. It reads employee cards and learner
 * cards; parents are notified when their child's card is scanned.
 *
 * An admin adds the device on the website and gets a one-time setup code; the
 * app trades it for a token with the "scanner" ability. Every scan is logged.
 */
class ScannerController extends Controller
{
    /** How long after a scan the guard can undo it. */
    public const UNDO_MINUTES = 2;

    /** Oldest queued (offline) scan that is still accepted. */
    public const OFFLINE_MAX_HOURS = 72;

    /** Most scans listed under the camera (a school gate sees hundreds a morning). */
    public const TODAY_LIMIT = 200;

    public function enroll(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|max:20',
            'device_name' => 'required|string|max:100',
        ]);

        $device = ScannerDevice::whereNull('revoked_at')
            ->where('setup_code_hash', ScannerDevice::hashCode($data['code']))
            ->where('setup_expires_at', '>', now())
            ->first();

        if (!$device) {
            return response()->json(['message' => 'That setup code is wrong or has expired. Ask an administrator for a new one (Scanner devices → New code).'], 422);
        }

        $device->setup_code_hash = null;
        $device->setup_expires_at = null;
        $device->enrolled_at = now();
        $device->last_seen_at = now();
        $device->save();
        $device->tokens()->delete();
        $token = $device->createToken($data['device_name'], ['scanner'])->plainTextToken;

        Audit::as('device: ' . $device->name, fn () => Audit::record('device.enrolled', "Scanner device \"{$device->name}\" was set up ({$data['device_name']})", 'device', $device->id));

        return response()->json([
            'token' => $token,
            'device' => ['id' => $device->id, 'name' => $device->name],
            'school' => config('app.name'),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    public function me(Request $request)
    {
        $device = $request->user();
        $device->forceFill(['last_seen_at' => now()])->saveQuietly();

        return response()->json([
            'device' => ['id' => $device->id, 'name' => $device->name],
            'server_time' => Carbon::now()->toIso8601String(),
        ]);
    }

    public function scan(Request $request, AttendanceRecorder $recorder)
    {
        $data = $request->validate([
            'code' => 'required|string|max:200',
            'client_id' => 'required|uuid',
            'scanned_at' => 'nullable|date',
            // The phone's clock when it sent a saved scan, to check that clock against the server's.
            'sent_at' => 'nullable|date',
        ]);
        $device = $request->user();
        $device->forceFill(['last_seen_at' => now()])->saveQuietly();

        // The same scan sent again (the app retries after a lost connection).
        if ($previous = ScanLog::where('client_id', $data['client_id'])->first()) {
            return $this->replay($previous);
        }

        $offline = !empty($data['scanned_at']);
        $now = Carbon::now();
        $at = $offline ? Carbon::parse($data['scanned_at'])->setTimezone(config('app.timezone')) : $now;
        $clock = ['device_time' => $offline ? $at->copy() : null, 'clock_offset' => null];

        if ($offline && !empty($data['sent_at'])) {
            // A phone whose clock is wrong saves wrong times. Measure how far off it is
            // now and correct the scan time by the same amount.
            $offset = (int) round(Carbon::parse($data['sent_at'])->diffInSeconds($now));
            $clock['clock_offset'] = $offset;
            if (abs($offset) > ScanLog::CLOCK_TOLERANCE_SECONDS) {
                $at = $at->copy()->addSeconds($offset);
            }
        }

        $log = fn (string $status, ?Employee $employee, array $body, int $code, ?array $result = null) => $this->logAndRespond(
            $device, $data['client_id'], $status, $employee, $at, $offline, $body, $code, $result, $clock,
        );

        if ($offline && ($at->gt($now->copy()->addMinutes(5)) || $at->lt($now->copy()->subHours(self::OFFLINE_MAX_HOURS)))) {
            return $log('too_old', null, [
                'status' => 'too_old',
                'message' => 'This saved scan is too old (or the phone\'s clock is wrong), so it wasn\'t recorded. Record it on the DTR page instead.',
            ], 422);
        }

        $card = EmployeeQr::parse($data['code']);
        if (!$card && ($learnerCard = StudentQr::parse($data['code']))) {
            return $this->scanLearner($learnerCard, $device, $data['client_id'], $at, $offline, $clock);
        }
        if (!$card) {
            return $log('invalid', null, ['status' => 'invalid', 'message' => 'This is not a valid SMNHS ID card.'], 422);
        }

        $employee = Employee::find($card['id']);
        if (!$employee) {
            return $log('unknown', null, ['status' => 'unknown', 'message' => 'No employee found for this QR code.'], 404);
        }
        if (!$employee->active) {
            return $log('inactive', $employee, ['status' => 'inactive', 'message' => "{$employee->full_name} is no longer an active employee.", 'employee' => $this->employeeJson($employee)], 422);
        }
        if ($card['version'] !== max(1, (int) $employee->card_version)) {
            return $log('replaced', $employee, ['status' => 'replaced', 'message' => "This card was replaced. Use {$employee->firstname}'s new card, and keep this one.", 'employee' => $this->employeeJson($employee)], 422);
        }

        $result = $recorder->record($employee, $at);
        $canUndo = !$offline && $result['status'] === 'recorded';

        return $log($result['status'], $employee, [
            'status' => $result['status'],
            'message' => $result['message'],
            'slot' => $result['slot'],
            'slot_label' => AttendanceRecorder::slotLabel($result['slot'], $employee),
            'time' => $result['time']->toIso8601String(),
            'employee' => $this->employeeJson($employee),
            'can_undo' => $canUndo,
            'offline' => $offline,
        ], 200, $result);
    }

    /** A learner's card: record the arrival or departure and tell their parents. */
    private function scanLearner(array $card, ScannerDevice $device, string $clientId, Carbon $at, bool $offline, array $clock)
    {
        $student = Student::find($card['id']);
        $respond = fn (string $status, array $body, int $code, ?array $result = null) => $this->logAndRespond(
            $device, $clientId, $status, null, $at, $offline, $body, $code, $result, $clock,
            ['student_id' => $student?->id, 'student_scan_id' => $status === 'recorded' ? $result['scan']->id : null],
        );

        if (!$student) {
            return $respond('unknown', ['status' => 'unknown', 'message' => 'No learner found for this QR code.'], 404);
        }
        if (!$student->active) {
            return $respond('inactive', ['status' => 'inactive', 'message' => "{$student->full_name} is no longer enrolled.", 'employee' => $this->learnerJson($student)], 422);
        }
        if ($card['version'] !== max(1, (int) $student->card_version)) {
            return $respond('replaced', ['status' => 'replaced', 'message' => "This card was replaced. Use {$student->firstname}'s new card, and keep this one.", 'employee' => $this->learnerJson($student)], 422);
        }

        $result = app(LearnerScanRecorder::class)->record($student, $at);
        $recorded = $result['status'] === 'recorded';

        $response = $respond($result['status'], [
            'status' => $result['status'],
            'message' => $result['message'],
            'slot' => $result['slot'],
            'slot_label' => StudentScan::label($result['slot']),
            'time' => $result['time']->toIso8601String(),
            'employee' => $this->learnerJson($student),
            'can_undo' => $recorded && !$offline,
            'offline' => $offline,
        ], 200, $result);

        if ($recorded) {
            $this->alertGuardians($student, $result['scan']->id, $result['scan']->direction, $result['scan']->scanned_at);
        }

        return $response;
    }

    /**
     * Notifies the learner's parents once the scanner has its answer, so a slow
     * push or mail server never holds up the line at the gate.
     */
    private function alertGuardians(Student $student, int $scanId, string $direction, Carbon $at, bool $undone = false): void
    {
        defer(function () use ($student, $scanId, $direction, $at, $undone) {
            foreach ($student->guardians()->get() as $guardian) {
                try {
                    $guardian->notify(new LearnerScanned($student, $scanId, $direction, $at, $undone));
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
    }

    /**
     * Takes back an accidental scan, within a couple of minutes, from the device that made it.
     */
    public function undo(Request $request, $scanId)
    {
        $device = $request->user();
        $log = ScanLog::where('scanner_device_id', $device->id)->find($scanId);
        if (!$log) {
            return response()->json(['message' => 'Scan not found.'], 404);
        }

        $refuse = fn (string $message) => response()->json(['message' => $message], 422);

        if ($log->student_id) {
            return $this->undoLearner($log, $device, $refuse);
        }

        if ($log->status !== 'recorded' || $log->offline || !$log->slot || !$log->attendance_id) {
            return $refuse('Only a scan just recorded on this device can be undone.');
        }
        if ($log->undone_at) {
            return $refuse('This scan was already undone.');
        }
        if ($log->created_at->lt(now()->subMinutes(self::UNDO_MINUTES))) {
            return $refuse('It\'s too late to undo this scan. Ask a timekeeper to correct it on the DTR page.');
        }

        return DB::transaction(function () use ($log, $device, $refuse) {
            $row = Attendance::lockForUpdate()->find($log->attendance_id);
            [$lastSlot] = $row ? AttendanceRecorder::lastScan($row) : [null];
            if (!$row || $lastSlot !== $log->slot || Carbon::parse($row->{$log->slot})->ne($log->scanned_at)) {
                return $refuse('Another scan came after this one, so it can\'t be undone here. Ask a timekeeper to correct it.');
            }

            $row->{$log->slot} = null;
            $row->save();
            $log->undone_at = now();
            $log->save();

            $employee = Employee::find($log->idemp);
            $label = AttendanceRecorder::slotLabel($log->slot, $employee);
            Audit::as('device: ' . $device->name, fn () => Audit::record('scan.undone',
                "Undid {$employee->full_name}'s {$label} scan at " . $log->scanned_at->format('g:i A') . ' on the scanner', 'employee', $employee->id));

            return response()->json(['message' => "$label removed.", 'slot' => $log->slot]);
        });
    }

    private function undoLearner(ScanLog $log, ScannerDevice $device, callable $refuse)
    {
        if ($log->status !== 'recorded' || $log->offline || !$log->student_scan_id) {
            return $refuse('Only a scan just recorded on this device can be undone.');
        }
        if ($log->undone_at) {
            return $refuse('This scan was already undone.');
        }
        if ($log->created_at->lt(now()->subMinutes(self::UNDO_MINUTES))) {
            return $refuse('It\'s too late to undo this scan. Ask an adviser or the timekeeper to correct it.');
        }

        return DB::transaction(function () use ($log, $device, $refuse) {
            $scan = StudentScan::lockForUpdate()->find($log->student_scan_id);
            if (!$scan) {
                return $refuse('This scan was already removed.');
            }
            $student = Student::find($scan->student_id);
            $date = $scan->date->toDateString();
            $scan->delete();
            LearnerScanRecorder::renumber($student->id, $date);
            $log->undone_at = now();
            $log->save();

            $label = StudentScan::label($log->slot);
            Audit::as('device: ' . $device->name, fn () => Audit::record('scan.undone',
                "Undid {$student->full_name}'s scan ({$label}) at " . $log->scanned_at->format('g:i A') . ' on the scanner', 'student', $student->id));
            $this->alertGuardians($student, $log->student_scan_id, $log->slot, $log->scanned_at, true);

            return response()->json(['message' => "$label removed.", 'slot' => $log->slot]);
        });
    }

    /**
     * Today's scans, newest first, for the list under the camera.
     */
    public function today()
    {
        $today = Carbon::today();
        // Yesterday's rows too: a night shift's time out this morning is on the day the shift started.
        $rows = Attendance::whereBetween('date', [$today->copy()->subDay()->toDateString(), $today->toDateString()])->get();
        $employees = Employee::whereIn('id', $rows->pluck('idemp'))->get()->keyBy('id');

        $entries = [];
        foreach ($rows as $row) {
            foreach (AttendanceRecorder::SLOTS as $slot => $label) {
                if ($row->$slot && Carbon::parse($row->$slot)->gte($today) && isset($employees[$row->idemp])) {
                    $entries[] = [
                        'slot' => $slot,
                        'slot_label' => AttendanceRecorder::slotLabel($slot, $employees[$row->idemp]),
                        'time' => Carbon::parse($row->$slot)->toIso8601String(),
                        'employee' => $this->employeeJson($employees[$row->idemp]),
                    ];
                }
            }
        }

        $learnerScans = StudentScan::with('student')->where('date', $today->toDateString())->orderByDesc('scanned_at')->limit(self::TODAY_LIMIT)->get();
        foreach ($learnerScans as $scan) {
            if ($scan->student) {
                $entries[] = [
                    'slot' => $scan->direction . '-' . $scan->id,
                    'slot_label' => StudentScan::label($scan->direction),
                    'time' => $scan->scanned_at->toIso8601String(),
                    'employee' => $this->learnerJson($scan->student),
                ];
            }
        }

        usort($entries, fn ($a, $b) => strcmp($b['time'], $a['time']));

        return response()->json(['date' => Carbon::today()->toDateString(), 'entries' => array_slice($entries, 0, self::TODAY_LIMIT)]);
    }

    private function logAndRespond(ScannerDevice $device, string $clientId, string $status, ?Employee $employee, Carbon $at, bool $offline, array $body, int $code, ?array $result, array $clock = [], array $extra = [])
    {
        $recordedSlot = $status === 'recorded' ? $result['slot'] : null;

        try {
            $log = ScanLog::create([
                'scanner_device_id' => $device->id,
                'idemp' => $employee?->id,
                'client_id' => $clientId,
                'status' => $status,
                'slot' => $recordedSlot,
                'attendance_id' => ($result['attendance'] ?? null)?->idattend,
                'scanned_at' => $at,
                'offline' => $offline,
            ] + $clock + $extra);
        } catch (QueryException $e) {
            // The same scan arrived twice at once: answer with the first one.
            if ($previous = ScanLog::where('client_id', $clientId)->first()) {
                return $this->replay($previous);
            }
            throw $e;
        }

        $body['scan_id'] = $status === 'recorded' ? $log->id : null;
        $body += ['can_undo' => false, 'offline' => $offline];
        $log->response = ['body' => $body, 'code' => $code];
        $log->save();

        return response()->json($body, $code);
    }

    private function replay(ScanLog $log)
    {
        $saved = $log->response ?? ['body' => ['status' => $log->status, 'message' => 'Already received.'], 'code' => 200];
        $body = $saved['body'];
        $body['replayed'] = true;
        if (!empty($body['can_undo'])) {
            $body['can_undo'] = !$log->undone_at && $log->created_at->gte(now()->subMinutes(self::UNDO_MINUTES));
        }

        return response()->json($body, $saved['code']);
    }

    /** A learner, in the shape the app shows for any card. Ids start with L so they never match an employee's. */
    private function learnerJson(Student $student): array
    {
        return [
            'id' => 'L' . $student->id,
            'name' => $student->full_name,
            'position' => $student->class_label,
            'photo_url' => $student->photo_url,
            'kind' => 'learner',
        ];
    }

    private function employeeJson(Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'name' => trim($employee->firstname . ' ' . $employee->lastname),
            'position' => $employee->position,
            'photo_url' => $employee->photo_url,
        ];
    }
}
