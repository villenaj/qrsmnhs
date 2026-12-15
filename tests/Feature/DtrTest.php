<?php

namespace Tests\Feature;

use App\Models\attendance;
use App\Support\DtrCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DtrTest extends TestCase
{
    use RefreshDatabase;

    private function scan(int $employeeId, string $date, ?string $amin, ?string $amout, ?string $pmin, ?string $pmout): void
    {
        $at = fn ($t) => $t ? "$date $t:00" : null;
        attendance::create([
            'idemp' => $employeeId, 'date' => $date,
            'amin' => $at($amin), 'amout' => $at($amout), 'pmin' => $at($pmin), 'pmout' => $at($pmout),
        ]);
    }

    private function day(array $record, string $date): array
    {
        return collect($record['days'])->first(fn ($d) => $d['date']->toDateString() === $date);
    }

    public function test_month_calculation(): void
    {
        config(['attendance.holidays' => ['2030-03-08']]);
        // March 2030: the 1st is a Friday. Employee starts on the 4th.
        $employee = $this->makeEmployee(['startdate' => '2030-03-04']);

        $this->scan($employee->id, '2030-03-04', '07:55', '12:00', '12:58', '17:01'); // on time
        $this->scan($employee->id, '2030-03-05', '08:10', '11:45', '13:05', '16:30'); // late 15m, undertime 45m
        $this->scan($employee->id, '2030-03-06', '07:50', '12:00', null, null);        // half day (AM)
        // 2030-03-07: nothing -> absent
        // 2030-03-08: holiday
        $this->scan($employee->id, '2030-03-09', '08:00', '12:00', null, null);        // Saturday

        $record = (new DtrCalculator)->month($employee, 2030, 3, Carbon::parse('2030-03-11'));

        $this->assertSame('', $this->day($record, '2030-03-01')['status']); // before start date
        $this->assertSame('present', $this->day($record, '2030-03-04')['status']);
        $this->assertSame(0, $this->day($record, '2030-03-04')['late']);
        $this->assertSame(0, $this->day($record, '2030-03-04')['undertime']);

        $this->assertSame(15, $this->day($record, '2030-03-05')['late']);
        $this->assertSame(45, $this->day($record, '2030-03-05')['undertime']);

        $this->assertSame('half day (AM)', $this->day($record, '2030-03-06')['status']);
        $this->assertSame('absent', $this->day($record, '2030-03-07')['status']);
        $this->assertSame('day off', $this->day($record, '2030-03-08')['status']);
        $this->assertSame('worked (day off)', $this->day($record, '2030-03-09')['status']);
        $this->assertSame('day off', $this->day($record, '2030-03-10')['status']);  // Sunday
        $this->assertSame('no scan yet', $this->day($record, '2030-03-11')['status']); // today
        $this->assertSame('', $this->day($record, '2030-03-12')['status']);           // future

        $this->assertSame(31, count($record['days']));
        $this->assertEquals(2.5, $record['totals']['present']);
        $this->assertEquals(1.5, $record['totals']['absent']);
        $this->assertSame(15, $record['totals']['late_minutes']);
        $this->assertSame(1, $record['totals']['late_count']);
        $this->assertSame(45, $record['totals']['undertime_minutes']);
    }

    public function test_dtr_pages(): void
    {
        $employee = $this->makeEmployee(['firstname' => 'Liza', 'lastname' => 'Garcia', 'startdate' => '2020-01-01']);
        $this->scan($employee->id, '2025-03-05', '08:10', '12:00', '13:00', '17:00');

        $this->actingAsAdmin();

        $this->get('/dtr')->assertOk()->assertSee('Liza Garcia');
        $this->get("/dtr/{$employee->id}?month=2025-03")->assertOk()->assertSee('March 2025')->assertSee('08:10 AM')->assertSee('0h 10m');
        $this->get("/dtr/{$employee->id}/print?month=2025-03")->assertOk()->assertSee('Daily Time Record')->assertSee('Liza Garcia');
        $this->get("/dtr/{$employee->id}?month=nonsense")->assertOk()->assertSee(now()->format('F Y'));
        $this->get('/dtr/9999999')->assertNotFound();
    }
}
