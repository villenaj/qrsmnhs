<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\DtrSignoff;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\Schedule;
use App\Models\User;
use App\Support\DtrCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Corrections, sign-off, leave, holidays, schedules, logins and backups.
 */
class RecordsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // March 2030 is over; the 1st is a Friday.
        Carbon::setTestNow('2030-04-10 09:00:00');
    }

    private function dayStatus(Employee $employee, string $date): string
    {
        $d = Carbon::parse($date);
        $record = (new DtrCalculator)->month($employee->fresh(), $d->year, $d->month);

        return collect($record['days'])->first(fn ($day) => $day['date']->toDateString() === $date)['status'];
    }

    private function correction(array $overrides = []): array
    {
        return array_merge([
            'date' => '2030-03-04', 'month' => '2030-03',
            'amin' => '07:30', 'amout' => '12:00', 'pmin' => '13:00', 'pmout' => '17:00',
            'reason' => 'Forgot to scan; confirmed by the principal',
        ], $overrides);
    }

    public function test_a_timekeeper_corrects_a_day_with_a_reason(): void
    {
        $employee = $this->makeEmployee(['startdate' => '2030-01-01']);
        $timekeeper = $this->makeTimekeeper();
        $this->actingAs($timekeeper);

        $this->post("/dtr/{$employee->id}/correct", $this->correction())
            ->assertRedirect(route('dtr', ['employee' => $employee->id, 'month' => '2030-03']));

        $row = Attendance::where('idemp', $employee->id)->firstOrFail();
        $this->assertSame('2030-03-04 07:30:00', Carbon::parse($row->amin)->format('Y-m-d H:i:s'));
        $this->assertSame($timekeeper->username, $row->edited_by);
        $this->assertSame('present', $this->dayStatus($employee, '2030-03-04'));

        $log = AuditLog::where('action', 'attendance.corrected')->firstOrFail();
        $this->assertSame($timekeeper->username, $log->actor);
        $this->assertSame(['from' => null, 'to' => '2030-03-04 07:30:00'], $log->changes['amin']);
    }

    public function test_corrections_need_a_reason_and_times_in_order(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($this->makeTimekeeper());

        $this->post("/dtr/{$employee->id}/correct", $this->correction(['reason' => '']))
            ->assertRedirect(route('dtr', ['employee' => $employee->id, 'month' => '2030-03']))
            ->assertSessionHasErrors('reason');
        $this->post("/dtr/{$employee->id}/correct", $this->correction(['amout' => '07:00']))->assertSessionHasErrors('amin');
        $this->post("/dtr/{$employee->id}/correct", $this->correction(['date' => '2030-05-01']))->assertSessionHasErrors('date');

        $this->assertSame(0, Attendance::count());
    }

    public function test_a_night_shift_time_out_can_be_on_the_next_day(): void
    {
        $schedule = Schedule::create(['name' => 'Night', 'type' => 'straight', 'shift_start' => '19:00', 'shift_end' => '07:00', 'workdays' => '1,2,3,4,5,6,7']);
        $employee = $this->makeEmployee(['schedule_id' => $schedule->id]);
        $this->actingAs($this->makeTimekeeper());

        $this->post("/dtr/{$employee->id}/correct", $this->correction(['amin' => '19:00', 'amout' => '', 'pmin' => '', 'pmout' => '07:00', 'pmout_next_day' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertSame('2030-03-05 07:00:00', Carbon::parse(Attendance::first()->pmout)->format('Y-m-d H:i:s'));
    }

    public function test_a_verified_month_is_locked_until_reopened(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($this->makeTimekeeper());

        // Not before the month is over.
        $this->post("/dtr/{$employee->id}/verify", ['month' => '2030-04'])->assertSessionHasErrors('month');

        $this->post("/dtr/{$employee->id}/verify", ['month' => '2030-03'])->assertSessionHasNoErrors();
        $this->assertTrue(DtrSignoff::isVerified($employee->id, '2030-03'));

        $this->post("/dtr/{$employee->id}/correct", $this->correction())->assertSessionHasErrors();
        $this->post("/dtr/{$employee->id}/leave", ['type' => 'Sick leave', 'start_date' => '2030-03-05', 'end_date' => '2030-03-05', 'month' => '2030-03'])
            ->assertSessionHasErrors();
        $this->assertSame(0, Attendance::count() + Leave::count());

        // Reopening needs a reason.
        $this->post("/dtr/{$employee->id}/unverify", ['month' => '2030-03'])->assertSessionHasErrors('reason');
        $this->post("/dtr/{$employee->id}/unverify", ['month' => '2030-03', 'reason' => 'Late sick leave form'])->assertSessionHasNoErrors();
        $this->post("/dtr/{$employee->id}/correct", $this->correction())->assertSessionHasNoErrors();
        $this->assertSame(1, Attendance::count());
        $this->assertTrue(AuditLog::where('action', 'dtr.unverified')->where('summary', 'like', '%Late sick leave form%')->exists());
    }

    public function test_leave_and_official_business_excuse_days(): void
    {
        $employee = $this->makeEmployee(['startdate' => '2030-01-01']);
        $this->actingAs($this->makeTimekeeper());

        $this->post("/dtr/{$employee->id}/leave", ['type' => 'Sick leave', 'start_date' => '2030-03-04', 'end_date' => '2030-03-05', 'month' => '2030-03'])
            ->assertSessionHasNoErrors();
        $this->post("/dtr/{$employee->id}/leave", ['type' => 'Official business', 'start_date' => '2030-03-06', 'end_date' => '2030-03-06', 'half' => 'pm', 'month' => '2030-03'])
            ->assertSessionHasNoErrors();
        // A half day spans one date only.
        $this->post("/dtr/{$employee->id}/leave", ['type' => 'Vacation leave', 'start_date' => '2030-03-07', 'end_date' => '2030-03-08', 'half' => 'am', 'month' => '2030-03'])
            ->assertSessionHasErrors('half');

        Attendance::create(['idemp' => $employee->id, 'date' => '2030-03-06', 'amin' => '2030-03-06 07:30:00', 'amout' => '2030-03-06 12:00:00']);

        $this->assertSame('Sick leave', $this->dayStatus($employee, '2030-03-04'));
        $this->assertSame('Sick leave', $this->dayStatus($employee, '2030-03-05'));
        $this->assertSame('AM present · PM Official business', $this->dayStatus($employee, '2030-03-06'));
        $this->assertSame('absent', $this->dayStatus($employee, '2030-03-07'));

        $record = (new DtrCalculator)->month($employee, 2030, 3);
        $this->assertEquals(2.5, $record['totals']['leave']);

        $leave = Leave::where('type', 'Sick leave')->first();
        $this->delete("/leave/{$leave->id}")->assertSessionHasNoErrors();
        $this->assertSame('absent', $this->dayStatus($employee, '2030-03-04'));
    }

    public function test_holidays_added_on_the_site_excuse_everyone(): void
    {
        $employee = $this->makeEmployee(['startdate' => '2030-01-01']);
        $this->actingAs($this->makeTimekeeper());

        $this->post('/holidays', ['date' => '2030-03-11', 'end_date' => '2030-03-12', 'name' => 'Town fiesta'])->assertSessionHasNoErrors();
        $this->post('/holidays', ['date' => '2030-03-13', 'name' => 'Founders day', 'half' => 'pm'])->assertSessionHasNoErrors();
        $this->assertSame(3, Holiday::count());

        $this->assertSame('holiday: Town fiesta', $this->dayStatus($employee, '2030-03-11'));
        $this->assertSame('holiday: Town fiesta', $this->dayStatus($employee, '2030-03-12'));
        $this->assertSame('AM absent · PM holiday: Founders day', $this->dayStatus($employee, '2030-03-13'));

        $this->get('/holidays?year=2030')->assertOk()->assertSee('Town fiesta');
        $this->delete('/holidays/' . Holiday::where('name', 'Founders day')->value('id'))->assertSessionHasNoErrors();
        $this->assertSame('absent', $this->dayStatus($employee, '2030-03-13'));
    }

    public function test_employees_see_only_their_own_dtr_and_certify_finished_months(): void
    {
        $employee = $this->makeEmployee(['firstname' => 'Liza', 'lastname' => 'Garcia']);
        $other = $this->makeEmployee(['firstname' => 'Pedro', 'lastname' => 'Penduko']);
        $this->actingAs($this->makeUser($employee, User::EMPLOYEE));

        $this->get('/my/dtr?month=2030-03')->assertOk()->assertSee('Garcia')->assertDontSee('Penduko');
        $this->get("/dtr/{$other->id}")->assertForbidden();

        $this->post('/my/dtr/certify', ['month' => '2030-04'])->assertSessionHasErrors('month');
        $this->post('/my/dtr/certify', ['month' => '2030-03'])->assertRedirect(route('my.dtr', ['month' => '2030-03']));
        $this->assertNotNull(DtrSignoff::for($employee->id, '2030-03')->certified_at);
    }

    public function test_schedules_can_be_added_edited_and_removed_when_unused(): void
    {
        $this->actingAsAdmin();

        $this->post('/schedules', ['name' => 'Guards', 'type' => 'straight', 'shift_start' => '19:00', 'shift_end' => '07:00', 'workdays' => [1, 2, 3, 4, 5, 6, 7]])
            ->assertSessionHasNoErrors();
        $schedule = Schedule::where('name', 'Guards')->firstOrFail();
        $this->assertTrue($schedule->isStraight());

        // A split schedule needs all four times.
        $this->post('/schedules', ['name' => 'Bad', 'type' => 'split', 'am_in' => '07:00', 'workdays' => [1]])
            ->assertSessionHasErrorsIn('addSchedule', ['am_out', 'pm_in', 'pm_out']);

        $this->patch("/schedules/{$schedule->id}", ['name' => 'Night guards', 'type' => 'straight', 'shift_start' => '18:00', 'shift_end' => '06:00', 'workdays' => [1, 2, 3, 4, 5]])
            ->assertSessionHasNoErrors();
        $this->assertSame('Night guards', $schedule->fresh()->name);

        $employee = $this->makeEmployee(['schedule_id' => $schedule->id]);
        $this->delete("/schedules/{$schedule->id}")->assertSessionHasErrors();
        $this->assertNotNull(Schedule::find($schedule->id));

        $employee->update(['schedule_id' => null]);
        $this->delete("/schedules/{$schedule->id}")->assertSessionHasNoErrors();
        $this->assertNull(Schedule::find($schedule->id));
        $this->get('/schedules')->assertOk();
    }

    public function test_admins_manage_logins_but_never_remove_the_last_admin(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser($this->makeEmployee(), User::EMPLOYEE);
        $this->actingAs($admin);

        $this->patch("/users/{$user->username}", ['role' => User::TIMEKEEPER, 'enabled' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(User::TIMEKEEPER, $user->fresh()->role);

        $this->patch("/users/{$user->username}", ['role' => User::TIMEKEEPER, 'enabled' => '0'])->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->disabled_at);

        $this->from('/users')->patch("/users/{$admin->username}", ['role' => User::EMPLOYEE, 'enabled' => '1'])->assertSessionHasErrors('user');
        $this->assertSame(User::ADMIN, $admin->fresh()->role);

        $this->get('/users')->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'like', 'user.%')->count());
    }

    public function test_history_page_can_be_searched(): void
    {
        $this->actingAsAdmin();
        $employee = $this->makeEmployee(['lastname' => 'Bautista']);
        $this->post("/employee/{$employee->id}/deactivate");
        $this->post('/holidays', ['date' => '2030-03-11', 'name' => 'Town fiesta']);

        $this->get('/history')->assertOk()->assertSee('Bautista')->assertSee('Town fiesta');
        $this->get('/history?q=Bautista')->assertOk()->assertSee('Bautista')->assertDontSee('Town fiesta');
        $this->actingAs($this->makeTimekeeper())->get('/history')->assertForbidden();
    }

    public function test_backup_export_and_import_round_trip(): void
    {
        $employee = $this->makeEmployee(['lastname' => 'Aquino']);
        Attendance::create(['idemp' => $employee->id, 'date' => '2030-03-04', 'amin' => '2030-03-04 07:30:00']);
        Holiday::create(['date' => '2030-03-11', 'name' => 'Town fiesta']);
        $path = sys_get_temp_dir() . '/qrsmnhs-backup-test-' . uniqid() . '.json.gz';

        try {
            $this->artisan('backup:export', ['--path' => $path])->assertSuccessful();
            $this->assertFileExists($path);

            Attendance::query()->delete();
            Holiday::query()->delete();
            Employee::query()->delete();

            $this->artisan('backup:import', ['file' => $path, '--force' => true])->assertSuccessful();
        } finally {
            @unlink($path);
        }

        $this->assertSame('Aquino', Employee::find($employee->id)->lastname);
        $this->assertSame(1, Attendance::count());
        $this->assertSame('2030-03-11', Holiday::first()->date->toDateString());
    }
}
