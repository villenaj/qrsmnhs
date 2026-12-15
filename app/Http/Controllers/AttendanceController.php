<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Attendance;
use App\Models\DtrSignoff;
use App\Models\Leave;
use App\Support\Audit;
use Illuminate\Validation\ValidationException;
use App\Models\Employee;
use App\Support\DtrCalculator;
use Illuminate\Support\Facades\DB;

use Carbon\Carbon;

class AttendanceController extends Controller
{
    //
    /**
     * Today's scans.
     */
    public function morning() {
        $today = Carbon::today();

        return view('attendance.list', [
            'title' => "Today's attendance",
            'subtitle' => $today->format('l, F j, Y'),
            'rows' => $this->todayScans()->orderBy('e.lastname')->orderBy('e.firstname')->get(),
            'showDate' => false,
            'month' => null,
        ]);
    }

    /**
     * Every scan in a month (?month=YYYY-MM, default this month).
     */
    public function afternoon(Request $request) {
        $month = $this->month($request);

        return view('attendance.list', [
            'title' => 'Monthly attendance',
            'subtitle' => $month->format('F Y'),
            'rows' => $this->scans()
                ->whereYear('a.date', $month->year)
                ->whereMonth('a.date', $month->month)
                ->orderByDesc('a.date')
                ->orderBy('e.lastname')
                ->orderBy('e.firstname')
                ->get(),
            'showDate' => true,
            'month' => $month->format('Y-m'),
        ]);
    }

    private function scans() {
        return DB::table('attendances as a')
            ->join('employees as e', 'a.idemp', '=', 'e.id')
            ->leftJoin('schedules as s', 'e.schedule_id', '=', 's.id')
            ->select('a.date', 'a.amin', 'a.amout', 'a.pmin', 'a.pmout', 'e.id as idemp', 'e.firstname', 'e.lastname', 's.type as schedule_type');
    }

    /**
     * Today's rows, plus night shifts that started yesterday and are still going
     * or ended today (a shift's row is dated the day it started).
     */
    private function todayScans() {
        $today = Carbon::today();

        return $this->scans()->where(fn ($q) => $q
            ->whereDate('a.date', $today)
            ->orWhere(fn ($q) => $q
                ->whereDate('a.date', $today->copy()->subDay())
                ->where('s.type', \App\Models\Schedule::STRAIGHT)
                ->where(fn ($q) => $q
                    ->where(fn ($q) => $q->whereNull('a.pmout')->where('a.amin', '>=', Carbon::now()->subHours(20)->toDateTimeString()))
                    ->orWhere('a.pmout', '>=', $today->toDateTimeString()))));
    }

    public function dtr(Request $request) {
        $emps = Employee::orderByDesc('active')->orderBy('lastname')->orderBy('firstname')->get();
        return view('/dtr')->with('emps', $emps)->with('month', $this->month($request)->format('Y-m'));
    }

    /**
     * One employee's DTR for a month (?month=YYYY-MM), loaded into the DTR page,
     * with the controls for corrections, leave and verifying.
     */
    public function dtrRecord(Request $request, DtrCalculator $dtr, $id) {
        $month = $this->month($request);
        $record = $dtr->month(Employee::findOrFail($id), $month->year, $month->month);

        return view('partials.dtr-record', [
            'record' => $record,
            'printable' => false,
            'mode' => 'staff',
            'leaves' => $this->leavesFor($id, $month),
            'leaveTypes' => Leave::TYPES,
        ]);
    }

    /**
     * Everyone's totals for a month as a spreadsheet (CSV), for payroll and reports.
     * Includes employees deactivated during or after the month.
     */
    public function export(Request $request, DtrCalculator $dtr) {
        $month = $this->month($request);
        $employees = Employee::with('schedule')
            ->where(fn ($q) => $q->where('active', true)->orWhere('deactivated_at', '>=', $month->toDateTimeString()))
            ->orderBy('lastname')->orderBy('firstname')
            ->get();

        Audit::record('dtr.exported', 'Exported the DTR summary for ' . $month->format('F Y') . " ({$employees->count()} employees)");

        $minutes = fn (int $m) => sprintf('%d:%02d', intdiv($m, 60), $m % 60);

        return response()->streamDownload(function () use ($employees, $dtr, $month, $minutes) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the names as UTF-8
            fputcsv($out, ['DTR summary', $month->format('F Y'), 'Exported ' . now()->format('M j, Y g:i A')]);
            fputcsv($out, [
                'Employee ID', 'Last name', 'First name', 'Position', 'Schedule', 'Status',
                'Days present', 'Absences (days)', 'Leave / OB (days)', 'Times late', 'Late (h:mm)', 'Undertime (h:mm)',
                'Late + undertime (minutes)', 'Corrected days', 'Offline scans to check', 'Certified by employee', 'Verified by', 'Verified on',
            ]);
            foreach ($employees as $employee) {
                $record = $dtr->month($employee, $month->year, $month->month);
                $t = $record['totals'];
                $signoff = $record['signoff'];
                fputcsv($out, [
                    $employee->id, $employee->lastname, $employee->firstname, $employee->position,
                    $record['schedule']->name, $employee->active ? 'Active' : 'Inactive',
                    $t['present'], $t['absent'], $t['leave'], $t['late_count'],
                    $minutes($t['late_minutes']), $minutes($t['undertime_minutes']), $t['late_minutes'] + $t['undertime_minutes'],
                    collect($record['days'])->filter(fn ($d) => $d['edited'])->count(),
                    $record['offline_to_check'],
                    $signoff?->certified_at?->format('Y-m-d') ?? '',
                    $signoff?->verified_by ?? '',
                    $signoff?->verified_at?->format('Y-m-d') ?? '',
                ]);
            }
            fclose($out);
        }, 'dtr-summary-' . $month->format('Y-m') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Printable page of the same DTR.
     */
    public function dtrPrint(Request $request, DtrCalculator $dtr, $id) {
        $month = $this->month($request);
        $record = $dtr->month(Employee::findOrFail($id), $month->year, $month->month);
        return view('dtr-print')->with('record', $record);
    }

    /**
     * Changes one day's scans. A reason is required and the change goes in the history.
     */
    public function correct(Request $request, $id) {
        return $this->onDtr($request, $id, function () use ($request, $id) {
            $employee = Employee::findOrFail($id);
            $time = ['nullable', 'date_format:H:i'];
            $data = $request->validate([
                'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
                'amin' => $time, 'amout' => $time, 'pmin' => $time, 'pmout' => $time,
                'pmout_next_day' => ['nullable', 'boolean'],
                'reason' => ['required', 'string', 'min:5', 'max:255'],
            ], ['reason.required' => 'Say why the record is being changed (for example "forgot to scan out; confirmed by the principal").']);

            $date = Carbon::parse($data['date']);
            $this->ensureNotVerified($employee, $date);

            $at = function (?string $value, bool $nextDay = false) use ($date) {
                if (!$value) return null;
                $moment = Carbon::parse($date->toDateString() . ' ' . $value);
                return ($nextDay ? $moment->addDay() : $moment)->format('Y-m-d H:i:s');
            };
            $new = [
                'amin' => $at($data['amin'] ?? null),
                'amout' => $at($data['amout'] ?? null),
                'pmin' => $at($data['pmin'] ?? null),
                'pmout' => $at($data['pmout'] ?? null, (bool) ($data['pmout_next_day'] ?? false)),
            ];

            // Times that are filled in must be in order.
            $filled = array_values(array_filter($new));
            $sorted = $filled;
            sort($sorted);
            if ($filled !== $sorted) {
                throw ValidationException::withMessages(['amin' => 'The times must be in order: AM in, AM out, PM in, PM out.']);
            }

            $row = Attendance::where('idemp', $employee->id)->whereDate('date', $date->toDateString())->first()
                ?? new Attendance(['idemp' => $employee->id, 'date' => $date->toDateString()]);
            $before = ['amin' => $row->amin, 'amout' => $row->amout, 'pmin' => $row->pmin, 'pmout' => $row->pmout];
            $changes = Audit::diff($before, $new);

            if (!$changes) {
                return back()->with('message', 'Nothing changed.');
            }

            $row->fill($new);
            $row->edited_by = $request->user()->username;
            $row->edit_reason = $data['reason'];
            $row->edited_at = now();
            $row->save();

            Audit::record('attendance.corrected', "Corrected {$employee->full_name}'s scans for " . $date->format('M j, Y') . ": {$data['reason']}",
                'employee', $employee->id, $changes);

            return $this->backToDtr($request, $employee, $date, 'Saved the corrected times for ' . $date->format('M j') . '.');
        });
    }

    public function verify(Request $request, $id) {
        return $this->onDtr($request, $id, function () use ($request, $id) {
            $employee = Employee::findOrFail($id);
            $month = $this->monthFromInput($request);
            $key = $month->format('Y-m');

            if ($month->copy()->endOfMonth()->isFuture()) {
                return $this->backToDtr($request, $employee, $month, null, 'A month can be verified once it is over.');
            }

            $signoff = DtrSignoff::firstOrNew(['idemp' => $employee->id, 'month' => $key]);
            $signoff->verified_by = $request->user()->username;
            $signoff->verified_at = now();
            $signoff->save();

            Audit::record('dtr.verified', "Verified {$employee->full_name}'s DTR for " . $month->format('F Y'), 'employee', $employee->id);

            return $this->backToDtr($request, $employee, $month, 'Verified. The month is now locked against changes.');
        });
    }

    public function unverify(Request $request, $id) {
        return $this->onDtr($request, $id, function () use ($request, $id) {
            $employee = Employee::findOrFail($id);
            $month = $this->monthFromInput($request);
            $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']])['reason'];

            $signoff = DtrSignoff::for($employee->id, $month->format('Y-m'));
            if ($signoff) {
                $signoff->verified_by = null;
                $signoff->verified_at = null;
                $signoff->save();
            }

            Audit::record('dtr.unverified', "Reopened {$employee->full_name}'s DTR for " . $month->format('F Y') . ": $reason", 'employee', $employee->id);

            return $this->backToDtr($request, $employee, $month, 'Reopened. The month can be changed again.');
        });
    }

    // ----- An employee's own DTR -----

    public function myDtr(Request $request, DtrCalculator $dtr) {
        $employee = $request->user()->employee;
        abort_unless($employee, 404);
        $month = $this->month($request);

        return view('my-dtr', [
            'record' => $dtr->month($employee, $month->year, $month->month),
            'leaves' => $this->leavesFor($employee->id, $month),
            // Waiting requests, and ones decided in the last 60 days.
            'requests' => \App\Models\LeaveRequest::where('idemp', $employee->id)
                ->where(fn ($q) => $q->where('status', \App\Models\LeaveRequest::PENDING)->orWhere('updated_at', '>=', now()->subDays(60)))
                ->latest()
                ->get(),
            'leaveTypes' => Leave::TYPES,
        ]);
    }

    public function myDtrPrint(Request $request, DtrCalculator $dtr) {
        $employee = $request->user()->employee;
        abort_unless($employee, 404);
        $month = $this->month($request);

        return view('dtr-print')->with('record', $dtr->month($employee, $month->year, $month->month));
    }

    /** The employee confirms their month is correct. */
    public function certify(Request $request) {
        $employee = $request->user()->employee;
        abort_unless($employee, 404);
        $month = $this->monthFromInput($request);

        if ($month->copy()->endOfMonth()->isFuture()) {
            return redirect()->route('my.dtr', ['month' => $month->format('Y-m')])->withErrors(['month' => 'You can certify a month once it is over.']);
        }

        $signoff = DtrSignoff::firstOrNew(['idemp' => $employee->id, 'month' => $month->format('Y-m')]);
        $signoff->certified_at = now();
        $signoff->save();

        Audit::record('dtr.certified', "{$employee->full_name} certified their DTR for " . $month->format('F Y'), 'employee', $employee->id);

        return redirect()->route('my.dtr', ['month' => $month->format('Y-m')])->with('status', 'Thank you. Your DTR for ' . $month->format('F Y') . ' is certified.');
    }

    private function leavesFor($employeeId, Carbon $month) {
        return Leave::where('idemp', $employeeId)
            ->where('start_date', '<=', $month->copy()->endOfMonth()->toDateString())
            ->where('end_date', '>=', $month->toDateString())
            ->orderBy('start_date')
            ->get();
    }

    /** Changes to a verified month must be reopened first. */
    public static function ensureNotVerified(Employee $employee, Carbon $date): void {
        if (DtrSignoff::isVerified($employee->id, $date->format('Y-m'))) {
            throw ValidationException::withMessages([
                'date' => $date->format('F Y') . ' has been verified. Reopen the month before changing it.',
            ]);
        }
    }

    private function backToDtr(Request $request, Employee $employee, Carbon $date, ?string $message, ?string $error = null) {
        $redirect = redirect()->route('dtr', ['employee' => $employee->id, 'month' => $date->format('Y-m')]);
        if ($request->expectsJson()) {
            return $error ? response()->json(['message' => $error], 422) : response()->json(['message' => $message]);
        }
        return $error ? $redirect->withErrors(['month' => $error]) : $redirect->with('message', $message);
    }

    private function monthFromInput(Request $request): Carbon {
        $value = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        return Carbon::createFromFormat('Y-m-d', "$value-01")->startOfDay();
    }

    private function month(Request $request): Carbon {
        $value = $request->query('month');
        if (is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value)) {
            return Carbon::createFromFormat('Y-m-d', "$value-01")->startOfDay();
        }
        return Carbon::today()->startOfMonth();
    }

    /**
     * Today's arrivals and departures for the dashboard (refreshed by AJAX).
     */
    public function recent() {
        $rows = $this->todayScans()->get();
        $todayStart = Carbon::today()->toDateTimeString();

        // Same order as before: PM out, PM in, AM out, AM in, each newest first.
        $entries = [];
        foreach (['pmout' => 'Departed', 'pmin' => 'Arrived', 'amout' => 'Departed', 'amin' => 'Arrived'] as $column => $status) {
            // Only scans made today (not the start of a night shift yesterday evening).
            $group = $rows->filter(fn ($row) => $row->$column && $row->$column >= $todayStart)->sortByDesc($column);
            foreach ($group as $row) {
                $entries[] = [
                    'name' => $row->firstname . ' ' . $row->lastname,
                    'status' => $status,
                    'time' => date('g:i A', strtotime($row->$column)),
                ];
            }
        }

        return view('partials.recentattendance')->with('entries', $entries);
    }

    /**
     * Who has checked in this morning / afternoon (refreshed by AJAX).
     */
    public function status() {
        $rows = $this->todayScans()
            ->orderBy('e.lastname')
            ->orderBy('e.firstname')
            ->get();

        return view('partials.attendancestatus')->with('rows', $rows);
    }
}
