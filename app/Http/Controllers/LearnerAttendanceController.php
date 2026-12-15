<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\StudentScan;
use App\Support\LearnerMonth;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Learners' gate attendance: a section's month (advisers and staff), a learner's own, and a parent's children. */
class LearnerAttendanceController extends Controller
{
	public function section(Request $request)
	{
		[$sections, $current] = $this->sectionFor($request);
		$month = LearnerMonth::month($request->query('month'));
		$students = $current ? $this->studentsOf($current) : collect();

		return view('learner-attendance', [
			'sections' => $sections,
			'current' => $current,
			'data' => LearnerMonth::build($students, $month),
		]);
	}

	/** The month as a spreadsheet laid out like School Form 2: boys, then girls; x = absent, T = tardy. */
	public function export(Request $request)
	{
		[, $current] = $this->sectionFor($request);
		abort_unless($current, 404);
		$month = LearnerMonth::month($request->query('month'));
		$data = LearnerMonth::build($this->studentsOf($current), $month);
		$schoolDays = array_filter($data['days'], fn ($day) => $day['type'] === 'school' || $day['type'] === 'future');

		$name = sprintf('SF2-grade-%s-%s-%s.csv', $current['grade_level'], preg_replace('/[^A-Za-z0-9]+/', '-', $current['section']), $month->format('Y-m'));

		return response()->streamDownload(function () use ($data, $schoolDays, $current, $month) {
			$out = fopen('php://output', 'w');
			fwrite($out, "\xEF\xBB\xBF");
			$put = fn (array $row) => fputcsv($out, $row, ',', '"', '');
			$put(['School Form 2 (SF2) Daily Attendance Report of Learners']);
			$put(['School', config('app.name')]);
			$put(['Grade and section', 'Grade ' . $current['grade_level'] . ' - ' . $current['section']]);
			$put(['Month', $month->format('F Y')]);
			$put(['Marks', 'blank = present, T = tardy, x = absent']);
			$put([]);
			$put(array_merge(['LRN', 'Name', 'Sex'], array_map(fn ($d) => $d['date']->format('j D'), array_values($schoolDays)), ['Absent', 'Tardy']));

			foreach (['M' => 'MALE', 'F' => 'FEMALE', null => 'NOT RECORDED'] as $sex => $label) {
				$group = array_filter($data['rows'], fn ($row) => ($row['student']->sex ?: null) === ($sex ?: null));
				if (!$group) {
					continue;
				}
				$put([$label]);
				$totals = ['absent' => 0, 'late' => 0];
				foreach ($group as $row) {
					$marks = [];
					foreach (array_keys($schoolDays) as $key) {
						$marks[] = match ($row['days'][$key]['status']) {
							LearnerMonth::ABSENT => 'x',
							LearnerMonth::LATE => 'T',
							default => '',
						};
					}
					$put(array_merge([$row['student']->lrn, $row['student']->formal_name, $row['student']->sex], $marks, [$row['absent'], $row['late']]));
					$totals['absent'] += $row['absent'];
					$totals['late'] += $row['late'];
				}
				$put(array_merge(['', $label . ' TOTAL', ''], array_fill(0, count($schoolDays), ''), [$totals['absent'], $totals['late']]));
			}
			fclose($out);
		}, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
	}

	/** A learner's own month. */
	public function mine(Request $request)
	{
		$student = $request->user()->student;
		$month = LearnerMonth::month($request->query('month'));

		return view('my-attendance', [
			'student' => $student,
			'data' => LearnerMonth::build(collect([$student]), $month),
			'today' => $this->todayOf($student),
		]);
	}

	/** A parent's children: today at a glance, and the chosen child's month. */
	public function family(Request $request)
	{
		$children = $request->user()->children()->where('active', true)->orderBy('firstname')->get();
		$child = $children->firstWhere('id', (int) $request->query('child')) ?? $children->first();
		$month = LearnerMonth::month($request->query('month'));

		return view('family', [
			'children' => $children,
			'child' => $child,
			'today' => $children->mapWithKeys(fn (Student $s) => [$s->id => $this->todayOf($s)]),
			'data' => LearnerMonth::build(collect([$child]), $month),
		]);
	}

	/** Today's scans of one learner, oldest first. */
	private function todayOf(Student $student)
	{
		return StudentScan::where('student_id', $student->id)->where('date', Carbon::today()->toDateString())->orderBy('scanned_at')->get();
	}

	/**
	 * The sections this login may see (staff: all; an adviser: their own) and
	 * the one asked for, or the first.
	 *
	 * @return array{0: \Illuminate\Support\Collection, 1: ?array{grade_level: int, section: string}}
	 */
	private function sectionFor(Request $request): array
	{
		$user = $request->user();
		$query = Student::active()->select('grade_level', 'section')->distinct()->orderBy('grade_level')->orderBy('section');
		if (!$user->isStaff()) {
			$query->advisedBy($user->employee);
		}
		$sections = $query->get()->map(fn ($s) => ['grade_level' => (int) $s->grade_level, 'section' => $s->section]);

		$asked = ['grade_level' => (int) $request->query('grade'), 'section' => (string) $request->query('section')];
		$current = $sections->first(fn ($s) => $s === $asked) ?? $sections->first();
		if ($request->query('section') && $current !== $asked) {
			abort(403);
		}

		return [$sections, $current];
	}

	private function studentsOf(array $section)
	{
		return Student::active()->where('grade_level', $section['grade_level'])->where('section', $section['section'])
			->orderByRaw("CASE sex WHEN 'M' THEN 0 WHEN 'F' THEN 1 ELSE 2 END")
			->orderBy('lastname')->orderBy('firstname')->get();
	}
}
