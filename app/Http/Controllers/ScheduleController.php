<?php

namespace App\Http\Controllers;

use App\Models\Schedule;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Working hours for groups of employees (teachers, guards on night shift, ...). */
class ScheduleController extends Controller
{
	public function index()
	{
		return view('schedules', [
			'schedules' => Schedule::withCount('employees')->orderBy('name')->get(),
			'default' => Schedule::officeDefault(),
		]);
	}

	public function store(Request $request)
	{
		$schedule = Schedule::create($this->validated($request, 'addSchedule'));
		Audit::record('schedule.added', "Added schedule {$schedule->name}: {$schedule->hoursLabel()}, {$schedule->workdaysLabel()}", 'schedule', $schedule->id);

		return redirect()->route('schedules')->with('message', "Added {$schedule->name}.");
	}

	public function update(Request $request, $id)
	{
		$schedule = Schedule::findOrFail($id);
		$before = $schedule->only($schedule->getFillable());
		$request->merge(['editing' => $schedule->id]);
		$schedule->fill($this->validated($request, 'editSchedule'))->save();

		if ($changes = Audit::diff($before, $schedule->only($schedule->getFillable()))) {
			Audit::record('schedule.updated', "Changed schedule {$schedule->name}", 'schedule', $schedule->id, $changes);
		}

		return redirect()->route('schedules')->with('message', "Saved {$schedule->name}. It applies to past months' DTRs too.");
	}

	public function destroy($id)
	{
		$schedule = Schedule::withCount('employees')->findOrFail($id);
		if ($schedule->employees_count) {
			return back()->withErrors(['schedule' => "{$schedule->employees_count} employees use {$schedule->name}. Move them to another schedule first."]);
		}
		$schedule->delete();
		Audit::record('schedule.removed', "Removed schedule {$schedule->name}", 'schedule', $id);

		return redirect()->route('schedules')->with('message', "Removed {$schedule->name}.");
	}

	private function validated(Request $request, string $bag): array
	{
		$time = ['nullable', 'date_format:H:i'];
		$data = $request->validateWithBag($bag, [
			'name' => ['required', 'string', 'max:100'],
			'type' => ['required', Rule::in([Schedule::SPLIT, Schedule::STRAIGHT])],
			'am_in' => array_merge($time, ['required_if:type,split']),
			'am_out' => array_merge($time, ['required_if:type,split']),
			'pm_in' => array_merge($time, ['required_if:type,split']),
			'pm_out' => array_merge($time, ['required_if:type,split']),
			'shift_start' => array_merge($time, ['required_if:type,straight']),
			'shift_end' => array_merge($time, ['required_if:type,straight', 'different:shift_start']),
			'grace_minutes' => ['nullable', 'integer', 'between:0,60'],
			'flex_until' => $time,
			'workdays' => ['required', 'array', 'min:1'],
			'workdays.*' => ['integer', 'between:1,7'],
		]);

		if ($data['type'] === Schedule::SPLIT
			&& !($data['am_in'] < $data['am_out'] && $data['am_out'] <= $data['pm_in'] && $data['pm_in'] < $data['pm_out'])) {
			throw ValidationException::withMessages(['am_in' => 'Morning and afternoon times must be in order within one day.'])->errorBag($bag);
		}

		$data['grace_minutes'] = (int) ($data['grace_minutes'] ?? 0);
		$data['flex_until'] = $data['flex_until'] ?? null;
		if ($data['flex_until'] && $data['type'] === Schedule::SPLIT
			&& !($data['am_in'] < $data['flex_until'] && $data['flex_until'] < $data['am_out'])) {
			throw ValidationException::withMessages(['flex_until' => 'The latest time in must be after the morning start and before the morning ends.'])->errorBag($bag);
		}
		if ($data['flex_until'] && $data['type'] === Schedule::STRAIGHT && $data['flex_until'] === $data['shift_start']) {
			throw ValidationException::withMessages(['flex_until' => 'The latest time in must be later than the shift start.'])->errorBag($bag);
		}

		$days = array_unique(array_map('intval', $data['workdays']));
		sort($days);
		$data['workdays'] = implode(',', $days);

		if ($data['type'] === Schedule::SPLIT) {
			$data['shift_start'] = $data['shift_end'] = null;
		} else {
			$data['am_in'] = $data['am_out'] = $data['pm_in'] = $data['pm_out'] = null;
		}

		return $data;
	}
}
