<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Schedule;
use App\Support\AttendanceRecorder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceRecorderTest extends TestCase
{
    use RefreshDatabase;

    private function scans(Employee $employee, string $date, array $times): array
    {
        $recorder = new AttendanceRecorder;

        return array_map(function ($time) use ($recorder, $employee, $date) {
            $result = $recorder->record($employee, Carbon::parse("$date $time"));
            return $result['status'] . ($result['slot'] ? ':' . $result['slot'] : '');
        }, $times);
    }

    public function test_a_full_day(): void
    {
        $employee = $this->makeEmployee();

        $this->assertSame(
            ['recorded:amin', 'duplicate:amin', 'recorded:amout', 'recorded:pmin', 'recorded:pmout', 'complete'],
            $this->scans($employee, '2030-03-04', ['07:30', '07:33', '12:01', '12:55', '17:05', '17:30']),
        );
    }

    public function test_forgotten_morning_checkout(): void
    {
        $employee = $this->makeEmployee();

        // AM in, then nothing until 13:30: that's an afternoon arrival, not AM out.
        $this->assertSame(
            ['recorded:amin', 'recorded:pmin', 'recorded:pmout'],
            $this->scans($employee, '2030-03-04', ['07:40', '13:30', '16:45']),
        );
    }

    public function test_afternoon_only(): void
    {
        $employee = $this->makeEmployee();

        $this->assertSame(
            ['recorded:pmin', 'recorded:pmout'],
            $this->scans($employee, '2030-03-04', ['12:40', '17:00']),
        );
    }

    public function test_morning_complete_before_noon(): void
    {
        $employee = $this->makeEmployee();

        $this->assertSame(
            ['recorded:amin', 'recorded:amout', 'complete'],
            $this->scans($employee, '2030-03-04', ['07:30', '11:00', '11:30']),
        );
    }

    public function test_each_day_gets_its_own_row(): void
    {
        $employee = $this->makeEmployee();

        $this->scans($employee, '2030-03-04', ['07:30']);
        $this->scans($employee, '2030-03-05', ['07:30']);

        $this->assertSame(2, \App\Models\Attendance::where('idemp', $employee->id)->count());
    }

    public function test_night_shift_time_out_goes_on_the_day_it_started(): void
    {
        $schedule = Schedule::create(['name' => 'Night guard', 'type' => 'straight', 'shift_start' => '19:00', 'shift_end' => '07:00', 'workdays' => '1,2,3,4,5,6,7']);
        $employee = $this->makeEmployee(['schedule_id' => $schedule->id]);
        $recorder = new AttendanceRecorder;

        $in = $recorder->record($employee, Carbon::parse('2030-03-04 18:55'));
        $this->assertSame(['recorded', 'amin'], [$in['status'], $in['slot']]);
        $this->assertSame('Time in', AttendanceRecorder::slotLabel('amin', $employee));

        $dup = $recorder->record($employee, Carbon::parse('2030-03-04 18:57'));
        $this->assertSame('duplicate', $dup['status']);

        $out = $recorder->record($employee, Carbon::parse('2030-03-05 07:02'));
        $this->assertSame(['recorded', 'pmout'], [$out['status'], $out['slot']]);
        $this->assertSame('2030-03-04', Carbon::parse($out['attendance']->date)->toDateString());

        // The next evening starts a new shift.
        $next = $recorder->record($employee, Carbon::parse('2030-03-05 19:01'));
        $this->assertSame(['recorded', 'amin'], [$next['status'], $next['slot']]);
        $this->assertSame(2, Attendance::where('idemp', $employee->id)->count());
    }

    public function test_custom_split_schedule_uses_its_own_noon(): void
    {
        $schedule = Schedule::create(['name' => 'Early', 'type' => 'split', 'am_in' => '06:00', 'am_out' => '10:00', 'pm_in' => '11:00', 'pm_out' => '15:00', 'workdays' => '1,2,3,4,5']);
        $employee = $this->makeEmployee(['schedule_id' => $schedule->id]);

        $this->assertSame(
            ['recorded:amin', 'recorded:amout', 'recorded:pmin', 'recorded:pmout'],
            $this->scans($employee, '2030-03-04', ['05:55', '10:30', '11:05', '15:02']),
        );
    }

    public function test_an_earlier_scan_arriving_late_is_put_in_order(): void
    {
        $employee = $this->makeEmployee();

        // 7:45 scanned at an online gate; then a 7:30 scan saved offline at another gate arrives.
        $this->assertSame(['recorded:amin', 'recorded:amin'], $this->scans($employee, '2030-03-04', ['07:45', '07:30']));

        $row = Attendance::first();
        $this->assertSame('07:30', Carbon::parse($row->amin)->format('H:i'));
        $this->assertSame('07:45', Carbon::parse($row->amout)->format('H:i'));

        // A late scan close to one already recorded is a duplicate, not a new time.
        $this->assertSame(['duplicate:amin'], $this->scans($employee, '2030-03-04', ['07:28']));
    }

    public function test_a_late_offline_afternoon_scan_lands_in_its_place(): void
    {
        $employee = $this->makeEmployee();
        $this->scans($employee, '2030-03-04', ['07:30', '17:05']); // AM in, then PM in (lunch not scanned)

        // The 12:02 lunch-out scan saved offline arrives at the end of the day.
        $this->assertSame(['recorded:amout'], $this->scans($employee, '2030-03-04', ['12:02']));

        $row = Attendance::first();
        $this->assertSame(['07:30', '12:02', '17:05', null], [
            Carbon::parse($row->amin)->format('H:i'), Carbon::parse($row->amout)->format('H:i'),
            Carbon::parse($row->pmin)->format('H:i'), $row->pmout,
        ]);
    }

    public function test_a_night_shift_time_in_arriving_after_its_time_out_is_paired(): void
    {
        $schedule = Schedule::create(['name' => 'Night guard', 'type' => 'straight', 'shift_start' => '19:00', 'shift_end' => '07:00', 'workdays' => '1,2,3,4,5,6,7']);
        $employee = $this->makeEmployee(['schedule_id' => $schedule->id]);
        $recorder = new AttendanceRecorder;

        // The 7:03 AM time out reaches the server first and looks like a new shift...
        $recorder->record($employee, Carbon::parse('2030-03-05 07:03'));
        // ...then the 6:55 PM time in from the evening before, saved offline, arrives.
        $in = $recorder->record($employee, Carbon::parse('2030-03-04 18:55'));

        $this->assertSame(['recorded', 'amin'], [$in['status'], $in['slot']]);
        $this->assertSame(1, Attendance::count());
        $row = Attendance::first();
        $this->assertSame('2030-03-04', Carbon::parse($row->date)->toDateString());
        $this->assertSame('2030-03-04 18:55', Carbon::parse($row->amin)->format('Y-m-d H:i'));
        $this->assertSame('2030-03-05 07:03', Carbon::parse($row->pmout)->format('Y-m-d H:i'));
    }
}
