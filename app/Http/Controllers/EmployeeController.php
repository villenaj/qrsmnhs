<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Schedule;
use App\Models\ScanLog;
use App\Support\Audit;
use App\Support\EmployeeQr;
use App\Support\PhotoStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
	public const POSITIONS = [
		'Teacher I',
		'Teacher II',
		'Teacher III',
		'Master Teacher I',
		'Master Teacher II',
		'Master Teacher III',
		'Head Teacher',
		'Administrator',
		'Administrative Staff',
		'Security Guard',
		'Utility',
		'Staff',
	];

	/** Fields recorded in the change history when they change. */
	private const AUDITED = ['id', 'firstname', 'middlename', 'lastname', 'age', 'position', 'birthday', 'startdate', 'email', 'phone', 'schedule_id'];

	public function employee(Request $request)
	{
		$showInactive = $request->query('show') === 'inactive';
		$employees = Employee::with('schedule')
			->where('active', !$showInactive)
			->orderBy('lastname')->orderBy('firstname')
			->get();

		$schedules = Schedule::orderBy('name')->get();
		$fields = [
			['label' => 'ID Number', 'type' => 'text', 'name' => 'id', 'required' => true, 'minlength' => 7, 'maxlength' => 7, 'inputmode' => 'numeric'],
			['label' => 'First name', 'type' => 'text', 'name' => 'firstname', 'required' => true],
			['label' => 'Middle name', 'type' => 'text', 'name' => 'middlename'],
			['label' => 'Last name', 'type' => 'text', 'name' => 'lastname', 'required' => true],
			['label' => 'Age', 'type' => 'number', 'name' => 'age', 'required' => true, 'min' => 18, 'max' => 70],
			['label' => 'Position', 'type' => 'select', 'name' => 'position', 'required' => true, 'options' => self::POSITIONS],
			['label' => 'Birthday', 'type' => 'date', 'name' => 'birthday', 'required' => true, 'min' => '1940-01-01', 'max' => now()->subYears(18)->format('Y-m-d')],
			['label' => 'Start date', 'type' => 'date', 'name' => 'startdate', 'required' => true],
			['label' => 'Email', 'type' => 'email', 'name' => 'email', 'required' => true],
			['label' => 'Phone', 'type' => 'tel', 'name' => 'phone', 'required' => true, 'minlength' => 11, 'maxlength' => 11, 'inputmode' => 'numeric'],
			['label' => 'Schedule', 'type' => 'schedule', 'name' => 'schedule_id'],
			['label' => 'Photo', 'type' => 'file', 'name' => 'image', 'accept' => 'image/*'],
		];

		return view('employee', [
			'employees' => $employees,
			'fields' => $fields,
			'positions' => self::POSITIONS,
			'schedules' => $schedules,
			'showInactive' => $showInactive,
			'inactiveCount' => Employee::where('active', false)->count(),
			'activeCount' => Employee::active()->count(),
		]);
	}

	public function saveEmployee(Request $request, PhotoStore $photos)
	{
		$data = $request->validateWithBag('addEmployee', $this->rules());

		$employee = new Employee;
		$employee->fill(collect($data)->except('image')->all());
		if ($request->hasFile('image')) {
			$employee->image = $photos->store($request->file('image'));
		}
		$employee->save();

		Audit::record('employee.added', "Added {$employee->full_name} ({$employee->id})", 'employee', $employee->id,
			Audit::diff([], $employee->only(self::AUDITED)));

		return redirect('/employee')->with('message', "Added {$employee->full_name}.");
	}

	public function update(Request $request, PhotoStore $photos, $id)
	{
		$employee = Employee::findOrFail($id);
		$before = $employee->only(self::AUDITED);

		$request->merge(['editing' => $employee->id]);
		$data = $request->validateWithBag('editEmployee', $this->rules($employee));

		$employee->fill(collect($data)->except(['image', 'editing'])->all());
		$photoChanged = false;
		if ($request->hasFile('image')) {
			$old = $employee->image;
			$employee->image = $photos->store($request->file('image'));
			$photos->delete($old);
			$photoChanged = true;
		}
		$employee->save();

		$changes = Audit::diff($before, $employee->only(self::AUDITED));
		if ($photoChanged) {
			$changes['photo'] = ['from' => 'old photo', 'to' => 'new photo'];
		}
		if ($changes) {
			Audit::record('employee.updated', "Updated {$employee->full_name} ({$employee->id})", 'employee', $employee->id, $changes);
		}

		return redirect()->back()->with('message', "Updated {$employee->full_name}.");
	}

	/**
	 * Staff who leave are deactivated, not deleted: their attendance is an official
	 * record. They can no longer scan in or sign in, and are hidden from lists.
	 */
	public function deactivate($id)
	{
		$employee = Employee::findOrFail($id);
		$employee->active = false;
		$employee->deactivated_at = now();
		$employee->save();

		Audit::record('employee.deactivated', "Deactivated {$employee->full_name} ({$employee->id})", 'employee', $employee->id);

		return redirect('/employee')->with('message', "Deactivated {$employee->full_name}. Their records are kept; find them under Inactive.");
	}

	public function reactivate($id)
	{
		$employee = Employee::findOrFail($id);
		$employee->active = true;
		$employee->deactivated_at = null;
		$employee->save();

		Audit::record('employee.reactivated', "Reactivated {$employee->full_name} ({$employee->id})", 'employee', $employee->id);

		return redirect('/employee?show=inactive')->with('message', "Reactivated {$employee->full_name}.");
	}

	/**
	 * Permanently removes an employee added by mistake. Refused once they have any
	 * attendance or leave: those must be kept, so deactivate them instead.
	 */
	public function delete(PhotoStore $photos, $id)
	{
		$employee = Employee::findOrFail($id);

		if (Attendance::where('idemp', $employee->id)->exists() || Leave::where('idemp', $employee->id)->exists()) {
			return redirect()->back()->withErrors(['employee' => "{$employee->full_name} has attendance records, so they can't be deleted. Deactivate them instead."]);
		}

		$name = $employee->full_name;
		$image = $employee->image;
		DB::transaction(function () use ($employee) {
			ScanLog::where('idemp', $employee->id)->update(['idemp' => null]);
			$employee->delete();
		});
		$photos->delete($image);

		Audit::record('employee.deleted', "Deleted {$name} ({$id}), who had no attendance records", 'employee', $id);

		return redirect()->back()->with('message', "Deleted {$name}.");
	}

	/**
	 * Lost card: the next card number makes the old card stop working.
	 */
	public function replaceCard($id)
	{
		$employee = Employee::findOrFail($id);
		$employee->card_version = max(1, (int) $employee->card_version) + 1;
		$employee->save();

		Audit::record('employee.card_replaced', "Replaced {$employee->full_name}'s QR card (now card {$employee->card_version}); the old card no longer works",
			'employee', $employee->id);

		return redirect()->route('employee.qrcards', ['id' => $employee->id]);
	}

	/**
	 * Printable QR cards for the scanner app: all active employees, or one with ?id=.
	 */
	public function qrCards(Request $request)
	{
		$employees = $request->filled('id')
			? Employee::where('id', $request->input('id'))->get()
			: Employee::active()->orderBy('lastname')->get();

		$cards = $employees->map(fn ($e) => ['employee' => $e, 'svg' => EmployeeQr::svg($e)]);

		return view('qrcards')->with('cards', $cards);
	}

	private function rules(?Employee $existing = null): array
	{
		return [
			'id' => ['required', 'digits:7', Rule::unique('employees', 'id')->ignore($existing?->id)],
			'firstname' => ['required', 'string', 'max:100'],
			'middlename' => ['nullable', 'string', 'max:100'],
			'lastname' => ['required', 'string', 'max:100'],
			'age' => ['required', 'integer', 'between:18,70'],
			'position' => ['required', Rule::in(self::POSITIONS)],
			'birthday' => ['required', 'date', 'before:-18 years'],
			'startdate' => ['required', 'date'],
			'email' => ['required', 'email', 'max:255', Rule::unique('employees', 'email')->ignore($existing?->id)],
			'phone' => ['required', 'digits:11'],
			'schedule_id' => ['nullable', 'integer', 'exists:schedules,id'],
			'image' => ['nullable', 'image', 'max:5120'],
		];
	}
}
