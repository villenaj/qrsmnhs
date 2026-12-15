<?php

namespace App\Http\Controllers;

use App\Models\employee;
use App\Support\EmployeeQr;
use App\Support\PhotoStore;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class empController extends Controller
{
	public const POSITIONS = [
		'Master Teacher I',
		'Master Teacher II',
		'Master Teacher III',
		'Administrator',
		'Staff',
	];

	public function employee()
	{
		$employees = employee::orderBy('lastname')->get();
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
			['label' => 'Photo', 'type' => 'file', 'name' => 'image', 'accept' => 'image/*'],
		];

		return view('employee')->with('employees', $employees)->with('fields', $fields)->with('positions', self::POSITIONS);
	}

	public function saveEmployee(Request $request, PhotoStore $photos)
	{
		$data = $request->validateWithBag('addEmployee', $this->rules());

		$employee = new employee;
		$employee->fill(collect($data)->except('image')->all());
		if ($request->hasFile('image')) {
			$employee->image = $photos->store($request->file('image'));
		}
		$employee->save();

		return redirect('/employee')->with('message', "Added {$employee->full_name}.");
	}

	public function update(Request $request, PhotoStore $photos, $id)
	{
		$employee = employee::findOrFail($id);

		$request->merge(['editing' => $employee->id]);
		$data = $request->validateWithBag('editEmployee', $this->rules($employee));

		$employee->fill(collect($data)->except(['image', 'editing'])->all());
		if ($request->hasFile('image')) {
			$old = $employee->image;
			$employee->image = $photos->store($request->file('image'));
			$photos->delete($old);
		}
		$employee->save();

		return redirect('/employee')->with('message', "Updated {$employee->full_name}.");
	}

	public function delete(PhotoStore $photos, $id)
	{
		$employee = employee::findOrFail($id);
		$name = $employee->full_name;
		$image = $employee->image;

		$employee->delete();
		$photos->delete($image);

		return redirect('/employee')->with('message', "Removed {$name}.");
	}

	/**
	 * Printable QR cards for the scanner app: all employees, or one with ?id=.
	 */
	public function qrCards(Request $request)
	{
		$employees = $request->filled('id')
			? employee::where('id', $request->input('id'))->get()
			: employee::orderBy('lastname')->get();

		$cards = $employees->map(fn ($e) => ['employee' => $e, 'svg' => EmployeeQr::svg($e->id)]);

		return view('qrcards')->with('cards', $cards);
	}

	private function rules(?employee $existing = null): array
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
			'image' => ['nullable', 'image', 'max:5120'],
		];
	}
}
