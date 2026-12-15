<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\attendance;
use App\Models\employee;
use App\Models\user;
use App\Support\AttendanceRecorder;
use App\Support\EmployeeQr;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * JSON API for the SMNHS QR scanner app.
 *
 * An administrator signs the scanner device in once; the device then keeps a
 * Sanctum token with the "scanner" ability and posts each QR code it reads.
 */
class ScannerController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'required|string|max:100',
        ]);

        $user = user::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'The email or password is incorrect.'], 401);
        }

        if (!$user->isAdmin()) {
            return response()->json(['message' => 'Only administrators can sign in a scanner.'], 403);
        }

        if (!$user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Confirm this account\'s email address on the website first.'], 403);
        }

        $token = $user->createToken($data['device_name'], ['scanner'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => ['username' => $user->username, 'email' => $user->email],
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
        $user = $request->user();
        return response()->json([
            'user' => ['username' => $user->username, 'email' => $user->email],
            'server_time' => Carbon::now()->toIso8601String(),
        ]);
    }

    public function scan(Request $request, AttendanceRecorder $recorder)
    {
        $data = $request->validate(['code' => 'required|string|max:200']);

        $employeeId = EmployeeQr::parse($data['code']);
        if (!$employeeId) {
            return response()->json([
                'status' => 'invalid',
                'message' => 'This is not a valid SMNHS employee QR code.',
            ], 422);
        }

        $employee = employee::find($employeeId);
        if (!$employee) {
            return response()->json([
                'status' => 'unknown',
                'message' => 'No employee found for this QR code.',
            ], 404);
        }

        $result = $recorder->record($employee);

        return response()->json([
            'status' => $result['status'],
            'message' => $result['message'],
            'slot' => $result['slot'],
            'slot_label' => $result['slot'] ? AttendanceRecorder::SLOTS[$result['slot']] : null,
            'time' => $result['time']->toIso8601String(),
            'employee' => $this->employeeJson($employee),
        ]);
    }

    /**
     * Today's scans, newest first, for the list under the camera.
     */
    public function today()
    {
        $rows = attendance::whereDate('date', Carbon::today()->toDateString())->get();
        $employees = employee::whereIn('id', $rows->pluck('idemp'))->get()->keyBy('id');

        $entries = [];
        foreach ($rows as $row) {
            foreach (AttendanceRecorder::SLOTS as $slot => $label) {
                if ($row->$slot && isset($employees[$row->idemp])) {
                    $entries[] = [
                        'slot' => $slot,
                        'slot_label' => $label,
                        'time' => Carbon::parse($row->$slot)->toIso8601String(),
                        'employee' => $this->employeeJson($employees[$row->idemp]),
                    ];
                }
            }
        }

        usort($entries, fn ($a, $b) => strcmp($b['time'], $a['time']));

        return response()->json(['date' => Carbon::today()->toDateString(), 'entries' => $entries]);
    }

    private function employeeJson(employee $employee): array
    {
        return [
            'id' => $employee->id,
            'name' => trim($employee->firstname . ' ' . $employee->lastname),
            'position' => $employee->position,
            'photo_url' => $employee->photo_url,
        ];
    }
}
