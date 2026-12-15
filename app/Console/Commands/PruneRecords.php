<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use App\Support\PhotoStore;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Removes records older than the retention period (RECORDS_RETENTION_YEARS),
 * so personal data isn't kept longer than the school decided. Without --force
 * it only shows what would be removed.
 *
 * Removed: attendance, learners' gate scans, leave, leave requests, DTR
 * sign-offs, the scan log and the change history from before the cutoff; and
 * employees and learners who left before the cutoff and have no records left,
 * with their login and photo.
 * Run backup:export first if a final copy must be kept.
 */
class PruneRecords extends Command
{
    protected $signature = 'records:prune
        {--before= : Remove records before this date (YYYY-MM-DD) instead of using RECORDS_RETENTION_YEARS}
        {--force : Remove them (otherwise only shows what would be removed)}';

    protected $description = 'Remove records older than the retention period';

    public function handle(PhotoStore $photos): int
    {
        $cutoff = $this->cutoff();
        if (!$cutoff) {
            $this->error('Set RECORDS_RETENTION_YEARS (e.g. 5), or give --before=YYYY-MM-DD. Nothing was removed.');
            return self::FAILURE;
        }
        if ($cutoff->gt(now()->subYear())) {
            $this->error('The cutoff must be at least a year ago. Nothing was removed.');
            return self::FAILURE;
        }

        $date = $cutoff->toDateString();
        $queries = [
            'attendance days' => DB::table('attendances')->where('date', '<', $date),
            'learner gate scans' => DB::table('student_scans')->where('date', '<', $date),
            'leave entries' => DB::table('leaves')->where('end_date', '<', $date),
            'leave requests' => DB::table('leave_requests')->where('end_date', '<', $date),
            'DTR sign-offs' => DB::table('dtr_signoffs')->where('month', '<', $cutoff->format('Y-m')),
            'scan log entries' => DB::table('scan_logs')->where('scanned_at', '<', $cutoff->toDateTimeString()),
            'change history entries' => DB::table('audit_logs')->where('created_at', '<', $cutoff->toDateTimeString()),
        ];

        $this->info('Records from before ' . $cutoff->format('F j, Y') . ':');
        $counts = [];
        foreach ($queries as $label => $query) {
            $counts[$label] = (clone $query)->count();
            $this->line(sprintf('  %-24s %d', $label, $counts[$label]));
        }
        $leavers = $this->leaversWithNothingLeft($cutoff);
        $this->line(sprintf('  %-24s %d', 'former employees', $leavers->count()) . ($leavers->isNotEmpty() ? ' (deactivated before then, with no later records)' : ''));
        $formerLearners = Student::where('active', false)->where('deactivated_at', '<', $cutoff->toDateTimeString())
            ->whereDoesntHave('scans', fn ($q) => $q->where('date', '>=', $date))->get();
        $this->line(sprintf('  %-24s %d', 'former learners', $formerLearners->count()) . ($formerLearners->isNotEmpty() ? ' (no longer enrolled before then, with no later scans)' : ''));

        if (!$this->option('force')) {
            $this->newLine();
            $this->comment('Nothing was removed. Run again with --force to remove these. Back up first (backup:export) if a final copy must be kept.');
            return self::SUCCESS;
        }

        $removedPhotos = [];
        DB::transaction(function () use ($queries, $leavers, $formerLearners, &$removedPhotos) {
            foreach ($queries as $query) {
                $query->delete();
            }
            foreach ($leavers as $employee) {
                DB::table('scan_logs')->where('idemp', $employee->id)->update(['idemp' => null]);
                User::where('idemp', $employee->id)->delete();
                $removedPhotos[] = $employee->image;
                $employee->delete();
            }
            foreach ($formerLearners as $student) {
                User::where('student_id', $student->id)->delete();
                $removedPhotos[] = $student->image;
                $student->delete();
            }
        });
        foreach (array_filter($removedPhotos) as $photo) {
            $photos->delete($photo);
        }

        $summary = collect($counts)->filter()->map(fn ($n, $label) => "$n $label")->push($leavers->count() . ' former employees')->push($formerLearners->count() . ' former learners')->join(', ');
        Audit::as('records:prune', fn () => Audit::record('records.pruned', 'Removed records from before ' . $cutoff->format('M j, Y') . ": $summary"));
        $this->info('Removed.');

        return self::SUCCESS;
    }

    private function cutoff(): ?Carbon
    {
        if ($before = $this->option('before')) {
            return Carbon::createFromFormat('Y-m-d', $before)->startOfDay();
        }
        $years = config('app.retention_years');

        // Whole years: everything before January 1st of the first year kept.
        return $years ? now()->subYears($years)->startOfYear() : null;
    }

    /** Employees deactivated before the cutoff who would have no records left. */
    private function leaversWithNothingLeft(Carbon $cutoff)
    {
        return Employee::where('active', false)
            ->where('deactivated_at', '<', $cutoff->toDateTimeString())
            ->get()
            ->filter(fn ($e) => !DB::table('attendances')->where('idemp', $e->id)->where('date', '>=', $cutoff->toDateString())->exists()
                && !DB::table('leaves')->where('idemp', $e->id)->where('end_date', '>=', $cutoff->toDateString())->exists()
                && !DB::table('dtr_signoffs')->where('idemp', $e->id)->where('month', '>=', $cutoff->format('Y-m'))->exists())
            ->values();
    }
}
