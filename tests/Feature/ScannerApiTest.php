<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\ScanLog;
use App\Models\ScannerDevice;
use App\Support\EmployeeQr;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScannerApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function scan(string $token, string $code, array $extra = [])
    {
        return $this->withToken($token)->postJson('/api/scanner/scan', ['code' => $code, 'client_id' => (string) Str::uuid()] + $extra);
    }

    public function test_admin_adds_a_device_and_the_app_sets_up_with_the_code(): void
    {
        $this->actingAsAdmin()->post('/devices', ['name' => 'Main gate'])->assertRedirect('/devices');
        $code = session('setup_code')['code'];
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
        // Real sessions are stored as JSON (tests use the array driver), so the flash must survive that.
        $this->session(['setup_code' => json_decode(json_encode(session('setup_code')), true)]);
        $this->get('/devices')->assertSee($code);

        // Case, spaces and dashes don't matter.
        $token = $this->postJson('/api/scanner/enroll', ['code' => strtolower(str_replace('-', ' ', $code)), 'device_name' => 'Samsung A15'])
            ->assertOk()->assertJsonPath('device.name', 'Main gate')->json('token');

        $this->withToken($token)->getJson('/api/scanner/me')->assertOk()->assertJsonPath('device.name', 'Main gate');

        // The code works once.
        $this->postJson('/api/scanner/enroll', ['code' => $code, 'device_name' => 'Another'])->assertStatus(422);
    }

    public function test_wrong_or_expired_codes_are_refused(): void
    {
        $this->actingAsAdmin()->post('/devices', ['name' => 'Main gate']);
        $code = session('setup_code')['code'];

        $this->postJson('/api/scanner/enroll', ['code' => 'AAAA-BBBB', 'device_name' => 'x'])->assertStatus(422);

        Carbon::setTestNow(now()->addMinutes(16));
        $this->postJson('/api/scanner/enroll', ['code' => $code, 'device_name' => 'x'])->assertStatus(422);
    }

    public function test_requests_without_a_token_or_from_a_browser_session_are_refused(): void
    {
        $this->getJson('/api/scanner/today')->assertUnauthorized();
        $this->postJson('/api/scanner/scan', ['code' => 'x'])->assertUnauthorized();

        // A signed-in admin's browser can't post scans.
        $this->actingAsAdmin();
        $this->postJson('/api/scanner/scan', ['code' => 'x', 'client_id' => (string) Str::uuid()])->assertUnauthorized();
    }

    public function test_scan_records_attendance_and_is_logged(): void
    {
        Carbon::setTestNow('2030-01-07 07:45:00');
        $employee = $this->makeEmployee(['firstname' => 'Ana', 'lastname' => 'Cruz']);
        $token = $this->scannerToken($device);

        $this->scan($token, EmployeeQr::payload($employee))
            ->assertOk()
            ->assertJson(['status' => 'recorded', 'slot' => 'amin', 'slot_label' => 'AM in', 'can_undo' => true, 'offline' => false, 'employee' => ['name' => 'Ana Cruz']]);

        $this->assertNotNull(Attendance::where('idemp', $employee->id)->first()->amin);
        $this->assertSame(1, ScanLog::where('scanner_device_id', $device->id)->where('status', 'recorded')->count());

        $this->withToken($token)->getJson('/api/scanner/today')->assertOk()->assertJsonPath('entries.0.employee.name', 'Ana Cruz');
    }

    public function test_old_cards_still_work_until_replaced(): void
    {
        $employee = $this->makeEmployee();
        $token = $this->scannerToken();
        $base = 'SMNHS1:' . $employee->id;
        $oldCard = $base . ':' . substr(hash_hmac('sha256', $base, config('services.qr.secret') ?: config('app.key')), 0, 16);

        $this->scan($token, $oldCard)->assertOk()->assertJsonPath('status', 'recorded');
    }

    public function test_a_replaced_card_stops_working(): void
    {
        Carbon::setTestNow('2030-01-07 07:45:00');
        $employee = $this->makeEmployee();
        $oldCard = EmployeeQr::payload($employee);
        $token = $this->scannerToken();

        $this->actingAsAdmin()->post("/employee/{$employee->id}/replace-card")->assertRedirect();
        $employee->refresh();
        $this->assertSame(2, $employee->card_version);

        $this->scan($token, $oldCard)->assertStatus(422)->assertJsonPath('status', 'replaced');
        $this->scan($token, EmployeeQr::payload($employee))->assertOk()->assertJsonPath('status', 'recorded');
        $this->assertTrue(AuditLog::where('action', 'employee.card_replaced')->exists());
    }

    public function test_forged_unknown_and_inactive_are_rejected(): void
    {
        $employee = $this->makeEmployee();
        $token = $this->scannerToken();
        $parts = explode(':', EmployeeQr::payload($employee));

        $this->scan($token, "SMNHS2:9999999:1:{$parts[3]}")->assertStatus(422)->assertJsonPath('status', 'invalid');
        $this->scan($token, 'not a card')->assertStatus(422)->assertJsonPath('status', 'invalid');
        $this->scan($token, EmployeeQr::payload((new Employee)->forceFill(['id' => 9999998, 'card_version' => 1])))
            ->assertNotFound()->assertJsonPath('status', 'unknown');

        $employee->forceFill(['active' => false])->save();
        $this->scan($token, EmployeeQr::payload($employee))->assertStatus(422)->assertJsonPath('status', 'inactive');
        $this->assertSame(0, Attendance::count());
    }

    public function test_the_same_scan_sent_twice_is_recorded_once(): void
    {
        Carbon::setTestNow('2030-01-07 07:45:00');
        $employee = $this->makeEmployee();
        $token = $this->scannerToken();
        $id = (string) Str::uuid();
        $body = ['code' => EmployeeQr::payload($employee), 'client_id' => $id];

        $first = $this->withToken($token)->postJson('/api/scanner/scan', $body)->assertOk()->json();
        Carbon::setTestNow('2030-01-07 12:05:00');
        // The app retries after a timeout, now as a saved scan with the original time.
        $again = $this->withToken($token)->postJson('/api/scanner/scan', $body + ['scanned_at' => '2030-01-07T07:45:00+08:00'])->assertOk()->json();

        $this->assertTrue($again['replayed']);
        $this->assertSame($first['scan_id'], $again['scan_id']);
        $this->assertNull(Attendance::first()->amout);
        $this->assertSame(1, ScanLog::count());
    }

    public function test_offline_scans_use_the_time_they_were_scanned(): void
    {
        Carbon::setTestNow('2030-01-07 10:00:00');
        $employee = $this->makeEmployee();
        $token = $this->scannerToken();

        $this->scan($token, EmployeeQr::payload($employee), ['scanned_at' => '2030-01-07T07:41:00+08:00'])
            ->assertOk()->assertJson(['status' => 'recorded', 'slot' => 'amin', 'offline' => true, 'can_undo' => false]);
        $this->assertSame('2030-01-07 07:41:00', Carbon::parse(Attendance::first()->amin)->format('Y-m-d H:i:s'));

        // Too old, or in the future (wrong clock): refused, not recorded.
        $this->scan($token, EmployeeQr::payload($employee), ['scanned_at' => '2030-01-03T07:41:00+08:00'])->assertStatus(422)->assertJsonPath('status', 'too_old');
        $this->scan($token, EmployeeQr::payload($employee), ['scanned_at' => '2030-01-07T11:00:00+08:00'])->assertStatus(422)->assertJsonPath('status', 'too_old');
    }

    public function test_an_accidental_scan_can_be_undone_briefly(): void
    {
        Carbon::setTestNow('2030-01-07 07:45:00');
        $employee = $this->makeEmployee();
        $token = $this->scannerToken();
        $this->scan($token, EmployeeQr::payload($employee));

        Carbon::setTestNow('2030-01-07 07:52:00');
        $scanId = $this->scan($token, EmployeeQr::payload($employee))->assertJsonPath('slot', 'amout')->json('scan_id');

        Carbon::setTestNow('2030-01-07 07:53:00');
        $this->withToken($token)->postJson("/api/scanner/scans/$scanId/undo")->assertOk()->assertJsonPath('slot', 'amout');
        $this->assertNull(Attendance::first()->amout);
        $this->assertNotNull(Attendance::first()->amin);
        $this->withToken($token)->postJson("/api/scanner/scans/$scanId/undo")->assertStatus(422);
        $this->assertTrue(AuditLog::where('action', 'scan.undone')->exists());

        // Too late.
        Carbon::setTestNow('2030-01-07 12:05:00');
        $late = $this->scan($token, EmployeeQr::payload($employee))->json('scan_id');
        Carbon::setTestNow('2030-01-07 12:08:00');
        $this->withToken($token)->postJson("/api/scanner/scans/$late/undo")->assertStatus(422);

        // Only from the device that made it.
        $other = $this->scannerToken();
        $this->app['auth']->forgetGuards();
        $this->withToken($other)->postJson("/api/scanner/scans/$late/undo")->assertNotFound();
    }

    public function test_removed_devices_stop_working(): void
    {
        $token = $this->scannerToken($device);
        $this->withToken($token)->getJson('/api/scanner/me')->assertOk();

        $this->actingAsAdmin()->post("/devices/{$device->id}/revoke")->assertRedirect('/devices');
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/scanner/me')->assertUnauthorized();
        $this->assertNotNull(ScannerDevice::find($device->id)->revoked_at);
    }

    public function test_logout_revokes_the_token(): void
    {
        $token = $this->scannerToken();

        $this->withToken($token)->postJson('/api/scanner/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/scanner/me')->assertUnauthorized();
    }

    public function test_a_wrong_phone_clock_is_measured_and_corrected(): void
    {
        Carbon::setTestNow('2030-01-07 10:00:00');
        $employee = $this->makeEmployee();
        $token = $this->scannerToken();

        // The phone's clock is 30 minutes slow: it saved the scan as 7:15 and sends at "9:30".
        $this->scan($token, EmployeeQr::payload($employee), [
            'scanned_at' => '2030-01-07T07:15:00+08:00',
            'sent_at' => '2030-01-07T09:30:00+08:00',
        ])->assertOk()->assertJson(['status' => 'recorded', 'slot' => 'amin']);

        $this->assertSame('07:45', Carbon::parse(Attendance::first()->amin)->format('H:i'));
        $log = ScanLog::first();
        $this->assertSame(1800, $log->clock_offset);
        $this->assertSame('07:15', $log->device_time->format('H:i'));
        $this->assertTrue($log->clockWasOff());
        $this->assertStringContainsString('30 min behind', $log->note());
    }

    public function test_saved_scans_worth_checking_are_flagged_on_the_dtr(): void
    {
        Carbon::setTestNow('2030-01-07 12:30:00');
        $employee = $this->makeEmployee(['startdate' => '2030-01-01']);
        $token = $this->scannerToken();

        // Clock right, sent soon after: nothing to check.
        $this->scan($token, EmployeeQr::payload($employee), ['scanned_at' => '2030-01-07T12:05:00+08:00', 'sent_at' => '2030-01-07T12:30:00+08:00']);
        // Clock right, but sent 4 hours later.
        $this->scan($token, EmployeeQr::payload($employee), ['scanned_at' => '2030-01-07T08:00:00+08:00', 'sent_at' => '2030-01-07T12:30:00+08:00']);
        // An old app that doesn't send its clock.
        Carbon::setTestNow('2030-01-08 09:00:00');
        $this->scan($token, EmployeeQr::payload($employee), ['scanned_at' => '2030-01-08T07:50:00+08:00']);

        $concerns = ScanLog::orderBy('id')->get()->map->concerns();
        $this->assertSame([], $concerns[0]);
        $this->assertStringContainsString('sent 4 h 30 min after', $concerns[1][0]);
        $this->assertStringContainsString('could not be checked', $concerns[2][0]);

        $record = (new \App\Support\DtrCalculator)->month($employee, 2030, 1);
        $this->assertSame(2, $record['offline_to_check']);

        $this->actingAs($this->makeTimekeeper())->get("/dtr/{$employee->id}?month=2030-01")
            ->assertOk()->assertSee('2 offline scans to check')->assertSee('sent 4 h 30 min after');
    }

    public function test_the_scanner_today_list_includes_a_night_shift_time_out(): void
    {
        $schedule = \App\Models\Schedule::create(['name' => 'Night', 'type' => 'straight', 'shift_start' => '19:00', 'shift_end' => '07:00', 'workdays' => '1,2,3,4,5,6,7']);
        $employee = $this->makeEmployee(['schedule_id' => $schedule->id]);
        $token = $this->scannerToken();

        Carbon::setTestNow('2030-01-06 18:55:00');
        $this->scan($token, EmployeeQr::payload($employee));
        Carbon::setTestNow('2030-01-07 07:02:00');
        $this->scan($token, EmployeeQr::payload($employee))->assertJsonPath('slot', 'pmout');

        $this->withToken($token)->getJson('/api/scanner/today')
            ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.slot_label', 'Time out');
    }
}
