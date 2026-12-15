<?php

namespace Tests\Feature;

use App\Models\employee;
use App\Support\AttendanceRecorder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceRecorderTest extends TestCase
{
    use RefreshDatabase;

    private function scans(employee $employee, string $date, array $times): array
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

        $this->assertSame(2, \App\Models\attendance::where('idemp', $employee->id)->count());
    }
}
