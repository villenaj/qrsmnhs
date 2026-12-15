<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Holidays and class/work suspensions: nobody is marked absent on them. */
class HolidayController extends Controller
{
	public function index(Request $request)
	{
		$year = (int) ($request->query('year') ?: now()->year);

		return view('holidays', [
			'year' => $year,
			'holidays' => Holiday::whereBetween('date', ["$year-01-01", "$year-12-31"])->orderBy('date')->get(),
			'fromEnv' => collect(config('attendance.holidays'))->filter(fn ($d) => str_starts_with($d, (string) $year))->values(),
		]);
	}

	public function store(Request $request)
	{
		$data = $request->validate([
			'date' => ['required', 'date_format:Y-m-d'],
			'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
			'name' => ['required', 'string', 'max:150'],
			'half' => ['nullable', Rule::in(['am', 'pm'])],
		]);

		$start = Carbon::parse($data['date']);
		$end = Carbon::parse($data['end_date'] ?? $data['date']);
		if ($start->diffInDays($end) > 31) {
			return back()->withInput()->withErrors(['end_date' => 'Add at most a month at a time.']);
		}

		$count = 0;
		for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
			Holiday::create(['date' => $day->toDateString(), 'name' => $data['name'], 'half' => $data['half'] ?? null]);
			$count++;
		}

		$when = $start->format('M j, Y') . ($count > 1 ? ' – ' . $end->format('M j, Y') : '') . (!empty($data['half']) ? ' (' . strtoupper($data['half']) . ')' : '');
		Audit::record('holiday.added', "Added holiday/suspension \"{$data['name']}\": $when", 'holiday', null);

		return redirect()->route('holidays', ['year' => $start->year])->with('message', "Added {$data['name']} ($when).");
	}

	public function destroy($id)
	{
		$holiday = Holiday::findOrFail($id);
		$holiday->delete();

		Audit::record('holiday.removed', "Removed holiday/suspension \"{$holiday->name}\" on " . $holiday->date->format('M j, Y'), 'holiday', $id);

		return redirect()->route('holidays', ['year' => $holiday->date->year])->with('message', "Removed {$holiday->name}.");
	}
}
