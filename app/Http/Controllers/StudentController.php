<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentScan;
use App\Support\Audit;
use App\Support\PhotoStore;
use App\Support\StudentQr;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Learner records: adding them one at a time or from a spreadsheet, and their QR cards. */
class StudentController extends Controller
{
	/** Columns of the import spreadsheet, in template order. */
	public const IMPORT_COLUMNS = [
		'lrn', 'lastname', 'firstname', 'middlename', 'sex', 'grade_level', 'section',
		'adviser_employee_id', 'email', 'guardian_name', 'guardian_email', 'guardian_phone',
	];

	private const IMPORT_MAX_ROWS = 5000;

	public function index(Request $request)
	{
		$showInactive = $request->query('show') === 'inactive';
		$grade = $request->query('grade');
		$section = $request->query('section');

		$students = Student::with('adviser')
			->where('active', !$showInactive)
			->when($grade, fn ($q) => $q->where('grade_level', $grade))
			->when($section, fn ($q) => $q->where('section', $section))
			->orderBy('grade_level')->orderBy('section')->orderBy('lastname')->orderBy('firstname')
			->get();

		// Today's first and last scan for each learner shown.
		$today = StudentScan::whereIn('student_id', $students->pluck('id'))
			->where('date', Carbon::today()->toDateString())
			->orderBy('scanned_at')->get()->groupBy('student_id');

		return view('students', [
			'students' => $students,
			'today' => $today,
			'showInactive' => $showInactive,
			'activeCount' => Student::active()->count(),
			'inactiveCount' => Student::where('active', false)->count(),
			'sections' => self::sections(),
			'grade' => $grade,
			'section' => $section,
			'advisers' => Employee::active()->orderBy('lastname')->orderBy('firstname')->get(),
		]);
	}

	public function store(Request $request, PhotoStore $photos)
	{
		$data = $this->validated($request);
		$student = new Student;
		$student->fill(collect($data)->except('image')->all());
		if ($request->hasFile('image')) {
			$student->image = $photos->store($request->file('image'));
		}
		$student->save();

		Audit::record('student.created', "Added learner {$student->full_name} ({$student->class_label})", 'student', $student->id);

		return back()->with('message', "Added {$student->full_name}.");
	}

	public function update(Request $request, PhotoStore $photos, $id)
	{
		$student = Student::findOrFail($id);
		$data = $this->validated($request, $student);

		$before = $student->only(self::auditedFields());
		$student->fill(collect($data)->except('image')->all());
		$oldPhoto = null;
		if ($request->hasFile('image')) {
			$oldPhoto = $student->image;
			$student->image = $photos->store($request->file('image'));
		}
		$student->save();
		if ($oldPhoto) {
			$photos->delete($oldPhoto);
		}

		$changes = Audit::diff($before, $student->only(self::auditedFields()));
		if ($changes || $oldPhoto !== null) {
			Audit::record('student.updated', "Updated learner {$student->full_name}", 'student', $student->id, $changes ?: null);
		}

		return back()->with('message', "Saved {$student->full_name}.");
	}

	public function deactivate($id)
	{
		$student = Student::findOrFail($id);
		$student->active = false;
		$student->deactivated_at = now();
		$student->save();
		Audit::record('student.deactivated', "Marked {$student->full_name} as no longer enrolled", 'student', $student->id);

		return back()->with('message', "{$student->full_name} is no longer enrolled. Their card stops working; their attendance is kept.");
	}

	public function reactivate($id)
	{
		$student = Student::findOrFail($id);
		$student->active = true;
		$student->deactivated_at = null;
		$student->save();
		Audit::record('student.reactivated', "Enrolled {$student->full_name} again", 'student', $student->id);

		return back()->with('message', "{$student->full_name} is enrolled again.");
	}

	/** A lost card: the old one stops working and a new one can be printed. */
	public function replaceCard($id)
	{
		$student = Student::findOrFail($id);
		$student->card_version = max(1, (int) $student->card_version) + 1;
		$student->save();
		Audit::record('student.card_replaced', "Replaced {$student->full_name}'s QR card (card {$student->card_version})", 'student', $student->id);

		return back()->with('message', "{$student->full_name}'s old card no longer works. Print the new one.");
	}

	public function qrCards(Request $request)
	{
		$students = Student::active()
			->when($request->query('id'), fn ($q, $id) => $q->whereKey($id))
			->when($request->query('grade'), fn ($q, $grade) => $q->where('grade_level', $grade))
			->when($request->query('section'), fn ($q, $section) => $q->where('section', $section))
			->orderBy('grade_level')->orderBy('section')->orderBy('lastname')->orderBy('firstname')
			->get();

		return view('student-qrcards', [
			'cards' => $students->map(fn (Student $s) => ['student' => $s, 'svg' => StudentQr::svg($s)]),
		]);
	}

	/** An empty spreadsheet with the right columns and one example row. */
	public function template()
	{
		$rows = [self::IMPORT_COLUMNS, ['123456789012', 'Dela Cruz', 'Juan', 'Santos', 'M', '7', 'Rizal', '', '', 'Maria Dela Cruz', 'parent@example.com', '09171234567']];

		return response()->streamDownload(function () use ($rows) {
			$out = fopen('php://output', 'w');
			foreach ($rows as $row) {
				fputcsv($out, $row, ',', '"', '');
			}
			fclose($out);
		}, 'learners-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
	}

	/**
	 * Adds or updates learners from a CSV file, matched by LRN. Nothing is saved
	 * unless every row is valid.
	 */
	public function import(Request $request)
	{
		$request->validate(['file' => 'required|file|mimes:csv,txt|max:4096']);
		$handle = fopen($request->file('file')->getRealPath(), 'r');

		$header = fgetcsv($handle, null, ',', '"', '');
		if (!$header) {
			return back()->withErrors(['import' => 'The file is empty.']);
		}
		$header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
		$missing = array_diff(['lrn', 'lastname', 'firstname', 'grade_level', 'section'], $header);
		if ($missing) {
			return back()->withErrors(['import' => 'The first row must name the columns. Missing: ' . implode(', ', $missing) . '. Download the template to see them.']);
		}

		$adviserIds = Employee::pluck('id')->map(fn ($id) => (string) $id)->flip();
		$rows = [];
		$errors = [];
		$seen = [];
		$line = 1;
		while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
			$line++;
			if (count(array_filter($values, fn ($v) => trim((string) $v) !== '')) === 0) {
				continue;
			}
			if (count($rows) >= self::IMPORT_MAX_ROWS) {
				$errors[] = 'More than ' . self::IMPORT_MAX_ROWS . ' learners: split the file.';
				break;
			}
			$row = [];
			foreach ($header as $i => $column) {
				$row[$column] = isset($values[$i]) ? trim((string) $values[$i]) : '';
			}
			$row = array_map(fn ($v) => $v === '' ? null : $v, $row);
			$row['sex'] = isset($row['sex']) ? strtoupper(substr($row['sex'], 0, 1)) : null;

			$validator = Validator::make($row, array_merge(self::rules(null, false), [
				'adviser_employee_id' => ['nullable', fn ($attr, $value, $fail) => isset($adviserIds[(string) $value]) ? null : $fail('No employee has ID ' . $value . '.')],
			]));
			if ($validator->fails()) {
				$errors[] = "Line $line: " . implode(' ', $validator->errors()->all());
				continue;
			}
			if (isset($seen[$row['lrn']])) {
				$errors[] = "Line $line: LRN {$row['lrn']} is also on line {$seen[$row['lrn']]}.";
				continue;
			}
			$seen[$row['lrn']] = $line;
			$rows[] = $row;
		}
		fclose($handle);

		if ($errors) {
			return back()->withErrors(['import' => array_slice($errors, 0, 15)])->with('import_failed', true);
		}
		if (!$rows) {
			return back()->withErrors(['import' => 'No learners found in the file.']);
		}

		[$added, $updated] = DB::transaction(function () use ($rows) {
			$added = $updated = 0;
			$existing = Student::whereIn('lrn', array_column($rows, 'lrn'))->get()->keyBy('lrn');
			foreach ($rows as $row) {
				$student = $existing[$row['lrn']] ?? new Student;
				$student->exists ? $updated++ : $added++;
				$fields = ['lrn', 'lastname', 'firstname', 'middlename', 'sex', 'grade_level', 'section', 'email', 'guardian_name', 'guardian_email', 'guardian_phone'];
				foreach ($fields as $field) {
					// A column left out of the file keeps what the record has.
					if (array_key_exists($field, $row)) {
						$student->$field = $row[$field];
					}
				}
				if (array_key_exists('adviser_employee_id', $row)) {
					$student->adviser_idemp = $row['adviser_employee_id'];
				}
				$student->save();
			}

			return [$added, $updated];
		});

		Audit::record('students.imported', "Imported learners from a spreadsheet: $added added, $updated updated");

		return back()->with('message', "Imported: $added added, $updated updated.");
	}

	/** Sections with active learners: [['grade_level' => 7, 'section' => 'Rizal'], ...] */
	public static function sections()
	{
		return Student::active()->select('grade_level', 'section')->distinct()
			->orderBy('grade_level')->orderBy('section')->get();
	}

	private function validated(Request $request, ?Student $student = null): array
	{
		return $request->validate(self::rules($student) + ['image' => 'nullable|image|max:5120']);
	}

	private static function rules(?Student $student, bool $withAdviser = true): array
	{
		$rules = [
			'lrn' => ['required', 'digits:12', Rule::unique('students', 'lrn')->ignore($student?->id)],
			'firstname' => 'required|string|max:100',
			'middlename' => 'nullable|string|max:100',
			'lastname' => 'required|string|max:100',
			'sex' => 'nullable|in:M,F',
			'grade_level' => 'required|integer|between:1,12',
			'section' => 'required|string|max:50',
			'email' => 'nullable|email|max:191',
			'guardian_name' => 'nullable|string|max:150',
			'guardian_email' => 'nullable|email|max:191',
			'guardian_phone' => 'nullable|string|max:30',
		];
		if ($withAdviser) {
			$rules['adviser_idemp'] = 'nullable|exists:employees,id';
		}
		if (!$student) {
			// The import matches existing learners by LRN instead.
			$rules['lrn'] = $withAdviser ? $rules['lrn'] : ['required', 'digits:12'];
		}

		return $rules;
	}

	private static function auditedFields(): array
	{
		return ['lrn', 'firstname', 'middlename', 'lastname', 'sex', 'grade_level', 'section', 'adviser_idemp', 'email', 'guardian_name', 'guardian_email', 'guardian_phone'];
	}
}
