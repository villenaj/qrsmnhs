<?php

namespace App\Http\Controllers;

use App\Models\Leave;
use App\Models\LeaveRequest;
use App\Notifications\LeaveRequestDecided;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Employees ask for leave or official business from My DTR; a timekeeper or
 * admin approves it (it then shows on the DTR) or rejects it with a reason.
 */
class LeaveRequestController extends Controller
{
	// ----- The employee's side -----

	public function store(Request $request)
	{
		$employee = $request->user()->employee;
		abort_unless($employee, 404);

		$data = $request->validateWithBag('leaveRequest', [
			'type' => ['required', Rule::in(Leave::TYPES)],
			'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . now()->subYear()->toDateString(), 'before_or_equal:' . now()->addYear()->toDateString()],
			'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:' . now()->addYear()->toDateString()],
			'half' => ['nullable', Rule::in(['am', 'pm'])],
			'reason' => ['required', 'string', 'min:3', 'max:500'],
		], ['reason.required' => 'Say briefly what it is for, e.g. "Seminar at the division office".']);

		if (!empty($data['half']) && $data['start_date'] !== $data['end_date']) {
			throw ValidationException::withMessages(['half' => 'A half day must start and end on the same date.'])->errorBag('leaveRequest');
		}
		if ($this->verifiedMonthIn($employee->id, Carbon::parse($data['start_date']), Carbon::parse($data['end_date']))) {
			throw ValidationException::withMessages(['start_date' => 'Those dates are in a month that has already been verified. Ask the timekeeper.'])->errorBag('leaveRequest');
		}

		$leaveRequest = LeaveRequest::create($data + ['idemp' => $employee->id]);
		Audit::record('leave_request.sent', "{$employee->full_name} requested {$leaveRequest->type}: {$leaveRequest->span()}", 'employee', $employee->id);

		return redirect()->route('my.dtr', ['month' => Carbon::parse($data['start_date'])->format('Y-m')])
			->with('status', "Your {$leaveRequest->type} request was sent. You'll get an email when it's decided.");
	}

	public function cancel(Request $request, $id)
	{
		$leaveRequest = LeaveRequest::where('idemp', $request->user()->idemp)->findOrFail($id);
		if (!$leaveRequest->isPending()) {
			return back()->withErrors(['request' => 'Only a request that is still waiting can be cancelled.']);
		}

		$leaveRequest->status = LeaveRequest::CANCELLED;
		$leaveRequest->save();
		Audit::record('leave_request.cancelled', "{$leaveRequest->employee->full_name} cancelled their {$leaveRequest->type} request: {$leaveRequest->span()}", 'employee', $leaveRequest->idemp);

		return back()->with('status', 'Request cancelled.');
	}

	// ----- Timekeepers and admins -----

	public function index(Request $request)
	{
		$decided = LeaveRequest::with('employee')
			->where('status', '!=', LeaveRequest::PENDING)
			->latest('updated_at')
			->limit(100)
			->get();

		return view('leave-requests', [
			'pending' => LeaveRequest::with('employee')->where('status', LeaveRequest::PENDING)->orderBy('start_date')->get(),
			'decided' => $decided,
		]);
	}

	public function approve(Request $request, $id)
	{
		$leaveRequest = $this->pendingForDecision($request, $id);
		$note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;

		for ($month = $leaveRequest->start_date->copy()->startOfMonth(); $month->lte($leaveRequest->end_date); $month->addMonth()) {
			try {
				AttendanceController::ensureNotVerified($leaveRequest->employee, $month);
			} catch (ValidationException $e) {
				return back()->withErrors(['request' => $month->format('F Y') . ' is verified for ' . $leaveRequest->employee->full_name . '. Reopen it on the DTR page first.']);
			}
		}

		DB::transaction(function () use ($request, $leaveRequest, $note) {
			$leave = Leave::create([
				'idemp' => $leaveRequest->idemp,
				'type' => $leaveRequest->type,
				'start_date' => $leaveRequest->start_date,
				'end_date' => $leaveRequest->end_date,
				'half' => $leaveRequest->half,
				'notes' => trim('Requested by the employee: ' . $leaveRequest->reason . ($note ? " Approval note: $note" : '')),
				'created_by' => $request->user()->username,
			]);
			$this->decide($request, $leaveRequest, LeaveRequest::APPROVED, $note, $leave->id);
		});

		Audit::record('leave_request.approved', "Approved {$leaveRequest->employee->full_name}'s {$leaveRequest->type}: {$leaveRequest->span()}", 'employee', $leaveRequest->idemp);
		$leaveRequest->employee->notify(new LeaveRequestDecided($leaveRequest));

		return back()->with('message', "Approved. It now shows on {$leaveRequest->employee->full_name}'s DTR.");
	}

	public function reject(Request $request, $id)
	{
		$leaveRequest = $this->pendingForDecision($request, $id);
		$note = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']], [
			'note.required' => 'Say why it isn\'t approved, so the employee knows.',
		])['note'];

		$this->decide($request, $leaveRequest, LeaveRequest::REJECTED, $note);
		Audit::record('leave_request.rejected', "Did not approve {$leaveRequest->employee->full_name}'s {$leaveRequest->type}: {$leaveRequest->span()}. Reason: $note", 'employee', $leaveRequest->idemp);
		$leaveRequest->employee->notify(new LeaveRequestDecided($leaveRequest));

		return back()->with('message', 'Not approved. The employee will get an email with your reason.');
	}

	private function pendingForDecision(Request $request, $id): LeaveRequest
	{
		$leaveRequest = LeaveRequest::with('employee')->findOrFail($id);

		if (self::isOwnDtr($request->user(), $leaveRequest->idemp)) {
			throw ValidationException::withMessages(['request' => 'You can\'t decide your own request. Another timekeeper or an administrator does.']);
		}
		if (!$leaveRequest->isPending()) {
			throw ValidationException::withMessages(['request' => 'This request was already ' . $leaveRequest->status . '.']);
		}

		return $leaveRequest;
	}

	private function decide(Request $request, LeaveRequest $leaveRequest, string $status, ?string $note, ?int $leaveId = null): void
	{
		$leaveRequest->status = $status;
		$leaveRequest->decided_by = $request->user()->username;
		$leaveRequest->decided_at = now();
		$leaveRequest->decision_note = $note;
		$leaveRequest->leave_id = $leaveId;
		$leaveRequest->save();
	}

	private function verifiedMonthIn($employeeId, Carbon $start, Carbon $end): bool
	{
		for ($month = $start->copy()->startOfMonth(); $month->lte($end); $month->addMonth()) {
			if (\App\Models\DtrSignoff::isVerified($employeeId, $month->format('Y-m'))) {
				return true;
			}
		}

		return false;
	}
}
