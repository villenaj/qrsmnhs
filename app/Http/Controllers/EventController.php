<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
	public const AUDIENCES = [
		'All',
		'Master Teacher I',
		'Master Teacher II',
		'Master Teacher III',
		'Administrator',
		'Staff',
	];

	/**
	 * Upcoming events and a calendar month (?month=YYYY-MM, default this month).
	 */
	public function event(Request $request)
	{
		$value = $request->query('month');
		$month = is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value)
			? Carbon::createFromFormat('Y-m-d', "$value-01")->startOfDay()
			: Carbon::today()->startOfMonth();

		$upcoming = Event::where('end', '>=', Carbon::now())->orderBy('start')->get();

		// Titles of the events on each day of the calendar month (Y-m-d => [titles]).
		$calendar = [];
		$inMonth = Event::where('start', '<=', $month->copy()->endOfMonth())
			->where('end', '>=', $month)
			->orderBy('start')
			->get();
		foreach ($inMonth as $event) {
			$day = Carbon::parse($event->start)->startOfDay()->max($month);
			$last = Carbon::parse($event->end)->startOfDay()->min($month->copy()->endOfMonth());
			for (; $day->lte($last); $day->addDay()) {
				$calendar[$day->format('Y-m-d')][] = $event->title;
			}
		}

		return view('event', [
			'upcoming' => $upcoming,
			'month' => $month,
			'calendar' => $calendar,
		]);
	}

	public function saveEvent(Request $request)
	{
		[$data, $start, $end] = $this->validated($request, 'addEvent');

		$event = new Event;
		$event->fill($data);
		$event->start = $start;
		$event->end = $end;
		$event->idemp = $request->user()->idemp;
		$event->save();

		Audit::record('event.added', "Added event \"{$event->title}\"", 'event', $event->id);

		return redirect('/event/eventmodify')->with('message', "Added \"{$event->title}\".");
	}

	public function update(Request $request, $id)
	{
		$event = Event::findOrFail($id);

		$request->merge(['editing' => $event->id]);
		[$data, $start, $end] = $this->validated($request, 'editEvent');

		$event->fill($data);
		$event->start = $start;
		$event->end = $end;
		$event->save();

		Audit::record('event.updated', "Updated event \"{$event->title}\"", 'event', $event->id);

		return redirect('/event/eventmodify')->with('message', "Updated \"{$event->title}\".");
	}

	public function delete($id)
	{
		$event = Event::findOrFail($id);
		$event->delete();

		Audit::record('event.removed', "Removed event \"{$event->title}\"", 'event', $id);

		return redirect('/event/eventmodify')->with('message', "Removed \"{$event->title}\".");
	}

	public function modify()
	{
		// Upcoming first (soonest at the top), then past events, most recent first.
		$now = Carbon::now();
		$events = Event::orderBy('start')->get();
		$events = $events->filter(fn ($e) => Carbon::parse($e->end)->gte($now))
			->concat($events->filter(fn ($e) => Carbon::parse($e->end)->lt($now))->reverse())
			->values();
		$fields = [
			['label' => 'Title', 'type' => 'text', 'name' => 'title', 'required' => true],
			['label' => 'Description', 'type' => 'textarea', 'name' => 'description', 'required' => true],
			['label' => 'Who', 'type' => 'select', 'name' => 'who', 'required' => true, 'options' => self::AUDIENCES],
			['label' => 'Start date', 'type' => 'date', 'name' => 'startdate', 'required' => true, 'min' => now()->format('Y-m-d')],
			['label' => 'Start time', 'type' => 'time', 'name' => 'starttime', 'required' => true],
			['label' => 'End date', 'type' => 'date', 'name' => 'enddate', 'required' => true, 'min' => now()->format('Y-m-d')],
			['label' => 'End time', 'type' => 'time', 'name' => 'endtime', 'required' => true],
			['label' => 'Location', 'type' => 'text', 'name' => 'location', 'required' => true],
		];

		return view('/event/eventmodify')->with('events', $events)->with('fields', $fields)->with('audiences', self::AUDIENCES);
	}

	/**
	 * @return array{0: array, 1: string, 2: string} the event fields, start and end
	 */
	private function validated(Request $request, string $bag): array
	{
		$data = $request->validateWithBag($bag, [
			'title' => ['required', 'string', 'max:255'],
			'description' => ['required', 'string', 'max:2000'],
			'who' => ['required', Rule::in(self::AUDIENCES)],
			'startdate' => ['required', 'date'],
			'starttime' => ['required', 'date_format:H:i,H:i:s'],
			'enddate' => ['required', 'date'],
			'endtime' => ['required', 'date_format:H:i,H:i:s'],
			'location' => ['required', 'string', 'max:255'],
		]);

		$start = Carbon::parse("{$data['startdate']} {$data['starttime']}");
		$end = Carbon::parse("{$data['enddate']} {$data['endtime']}");

		if ($end->lte($start)) {
			throw ValidationException::withMessages(['endtime' => 'The event must end after it starts.'])->errorBag($bag);
		}

		return [
			collect($data)->only(['title', 'description', 'who', 'location'])->all(),
			$start->format('Y-m-d H:i:s'),
			$end->format('Y-m-d H:i:s'),
		];
	}
}
