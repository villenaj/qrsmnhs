<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Leave;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Leave and official business: days that are not absences. */
class LeaveController extends Controller
{
	public function store(Request $request, $id)
	{
		return $this->onDtr($request, $id, function () use ($request, $id) {
			$employee = Employee::findOrFail($id);
			$data = $request->validate([
				'type' => ['required', Rule::in(Leave::TYPES)],
				'start_date' => ['required', 'date_format:Y-m-d'],
				'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
				'half' => ['nullable', Rule::in(['am', 'pm'])],
				'notes' => ['nullable', 'string', 'max:500'],
			]);
			if (!empty($data['half']) && $data['start_date'] !== $data['end_date']) {
				return back()->withErrors(['half' => 'A half day must start and end on the same date.']);
			}

			$start = Carbon::parse($data['start_date']);
			$end = Carbon::parse($data['end_date']);
			for ($month = $start->copy()->startOfMonth(); $month->lte($end); $month->addMonth()) {
				AttendanceController::ensureNotVerified($employee, $month);
			}

			$leave = Leave::create($data + ['idemp' => $employee->id, 'created_by' => $request->user()->username]);

			Audit::record('leave.added', "Added {$leave->type} for {$employee->full_name}: " . $this->span($leave), 'employee', $employee->id,
				Audit::diff([], ['type' => $leave->type, 'dates' => $this->span($leave), 'notes' => $leave->notes]));

			return redirect()->route('dtr', ['employee' => $employee->id, 'month' => $start->format('Y-m')])
				->with('message', "Added {$leave->type}: " . $this->span($leave) . '.');
		});
	}

	public function destroy(Request $request, $leaveId)
	{
		$leave = Leave::findOrFail($leaveId);

		return $this->onDtr($request, $leave->idemp, function () use ($request, $leaveId) {
			$leave = Leave::with('employee')->findOrFail($leaveId);
			AttendanceController::ensureNotVerified($leave->employee, $leave->start_date);
			AttendanceController::ensureNotVerified($leave->employee, $leave->end_date);

			$leave->delete();
			Audit::record('leave.removed', "Removed {$leave->type} for {$leave->employee->full_name}: " . $this->span($leave), 'employee', $leave->idemp);

			return redirect()->route('dtr', ['employee' => $leave->idemp, 'month' => $leave->start_date->format('Y-m')])
				->with('message', "Removed {$leave->type}.");
		});
	}

	private function span(Leave $leave): string
	{
		$text = $leave->start_date->format('M j, Y');
		if (!$leave->start_date->eq($leave->end_date)) {
			$text .= ' – ' . $leave->end_date->format('M j, Y');
		}
		if ($leave->half) {
			$text .= ' (' . strtoupper($leave->half) . ' only)';
		}

		return $text;
	}
}
