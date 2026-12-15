<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Schedule;
use App\Support\DtrCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Grace periods and flexible hours. */
class ScheduleRulesTest extends TestCase
{
    use RefreshDatabase;

    private function day($employee, string $date, array $times): array
    {
        $at = fn ($t) => $t ? "$date $t:00" : null;
        [$amin, $amout, $pmin, $pmout] = array_map($at, $times);
        Attendance::create(['idemp' => $employee->id, 'date' => $date, 'amin' => $amin, 'amout' => $amout, 'pmin' => $pmin, 'pmout' => $pmout]);
        $d = Carbon::parse($date);
        $record = (new DtrCalculator)->month($employee->fresh(), $d->year, $d->month, $d->copy()->addMonth());

        return collect($record['days'])->first(fn ($day) => $day['date']->toDateString() === $date);
    }

    private function split(array $extra = []): Schedule
    {
        return Schedule::create($extra + ['name' => 'Office', 'type' => 'split', 'am_in' => '08:00', 'am_out' => '12:00', 'pm_in' => '13:00', 'pm_out' => '17:00', 'workdays' => '1,2,3,4,5']);
    }

    public function test_arrivals_within_the_grace_period_are_not_late(): void
    {
        $employee = $this->makeEmployee(['schedule_id' => $this->split(['grace_minutes' => 10])->id, 'startdate' => '2030-01-01']);

        $this->assertSame(0, $this->day($employee, '2030-03-04', ['08:10', '12:00', '13:05', '17:00'])['late']);
        // Beyond it, lateness counts from the start.
        $this->assertSame(11, $this->day($employee, '2030-03-05', ['08:11', '12:00', '13:00', '17:00'])['late']);
    }

    public function test_office_hours_grace_comes_from_the_settings(): void
    {
        config(['attendance.grace_minutes' => 15]);
        $employee = $this->makeEmployee(['startdate' => '2030-01-01']);

        $this->assertSame(0, $this->day($employee, '2030-03-04', ['08:14', '12:00', '13:00', '17:00'])['late']);
        $this->assertStringContainsString('15 min grace', Schedule::officeDefault()->rulesLabel());
    }

    public function test_flexible_hours_count_late_after_the_latest_time_in_and_undertime_by_hours_worked(): void
    {
        $employee = $this->makeEmployee(['schedule_id' => $this->split(['flex_until' => '09:00'])->id, 'startdate' => '2030-01-01']);

        // In at 8:45 and out at 17:45: a full 8 hours. Not late, no undertime.
        $day = $this->day($employee, '2030-03-04', ['08:45', '12:00', '13:00', '17:45']);
        $this->assertSame([0, 0], [$day['late'], $day['undertime']]);

        // In at 8:45, out at 17:00: 45 minutes short.
        $day = $this->day($employee, '2030-03-05', ['08:45', '12:00', '13:00', '17:00']);
        $this->assertSame([0, 45], [$day['late'], $day['undertime']]);

        // In at 9:20: 20 minutes late; stays until 18:20, so no undertime.
        $day = $this->day($employee, '2030-03-06', ['09:20', '12:00', '13:00', '18:20']);
        $this->assertSame([20, 0], [$day['late'], $day['undertime']]);

        // Coming in before the earliest start doesn't count as extra time.
        $day = $this->day($employee, '2030-03-07', ['07:00', '12:00', '13:00', '16:00']);
        $this->assertSame([0, 60], [$day['late'], $day['undertime']]);

        // Back from lunch 10 minutes late and leaving at the usual time: 10 minutes short,
        // counted once, as undertime, not also as lateness.
        $day = $this->day($employee, '2030-03-08', ['08:50', '12:00', '13:10', '17:50']);
        $this->assertSame([0, 10], [$day['late'], $day['undertime']]);

        // Staying 10 minutes longer makes up for it.
        $day = $this->day($employee, '2030-03-11', ['08:50', '12:00', '13:10', '18:00']);
        $this->assertSame([0, 0], [$day['late'], $day['undertime']]);

        // An afternoon-only day is late after the afternoon start.
        $day = $this->day($employee, '2030-03-12', [null, null, '13:20', '17:00']);
        $this->assertSame([20, 20], [$day['late'], $day['undertime']]);
    }

    public function test_flexible_night_shift(): void
    {
        $schedule = Schedule::create(['name' => 'Night', 'type' => 'straight', 'shift_start' => '19:00', 'shift_end' => '07:00', 'flex_until' => '20:00', 'workdays' => '1,2,3,4,5,6,7']);
        $employee = $this->makeEmployee(['schedule_id' => $schedule->id, 'startdate' => '2030-01-01']);
        $row = fn ($date, $in, $out) => Attendance::create(['idemp' => $employee->id, 'date' => $date, 'amin' => $in, 'pmout' => $out]);
        $row('2030-03-04', '2030-03-04 19:40:00', '2030-03-05 07:40:00'); // 12 hours from 19:40: fine
        $row('2030-03-05', '2030-03-05 20:15:00', '2030-03-06 07:00:00'); // 15 late, 75 short

        $days = collect((new DtrCalculator)->month($employee, 2030, 3, Carbon::parse('2030-04-01'))['days'])->keyBy(fn ($d) => $d['date']->toDateString());
        $this->assertSame([0, 0], [$days['2030-03-04']['late'], $days['2030-03-04']['undertime']]);
        $this->assertSame([15, 75], [$days['2030-03-05']['late'], $days['2030-03-05']['undertime']]);
    }

    public function test_schedule_form_saves_and_checks_the_rules(): void
    {
        $this->actingAsAdmin();
        $base = ['name' => 'Flexi', 'type' => 'split', 'am_in' => '07:00', 'am_out' => '12:00', 'pm_in' => '13:00', 'pm_out' => '16:00', 'workdays' => [1, 2, 3, 4, 5]];

        $this->post('/schedules', $base + ['grace_minutes' => 5, 'flex_until' => '09:00'])->assertSessionHasNoErrors();
        $schedule = Schedule::where('name', 'Flexi')->firstOrFail();
        $this->assertSame([5, '09:00'], [(int) $schedule->grace_minutes, $schedule->flex_until]);
        $this->get('/schedules')->assertSee('flexible: in by 09:00, 5 min grace');

        $this->post('/schedules', ['name' => 'Bad'] + $base + ['flex_until' => '12:30'])->assertSessionHasErrorsIn('addSchedule', 'flex_until');
        $this->post('/schedules', ['name' => 'Bad'] + $base + ['grace_minutes' => 90])->assertSessionHasErrorsIn('addSchedule', 'grace_minutes');
    }
}
