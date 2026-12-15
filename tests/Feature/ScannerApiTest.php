<?php

namespace Tests\Feature;

use App\Support\EmployeeQr;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScannerApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function token(): string
    {
        $admin = $this->makeAdmin('secret-pass');

        return $this->postJson('/api/scanner/login', [
            'email' => $admin->email,
            'password' => 'secret-pass',
            'device_name' => 'Gate tablet',
        ])->assertOk()->json('token');
    }

    public function test_only_admins_can_sign_in_a_scanner(): void
    {
        $user = $this->makeUser($this->makeEmployee(), 'User', 'secret-pass');
        $admin = $this->makeAdmin('secret-pass');

        $this->postJson('/api/scanner/login', ['email' => $user->email, 'password' => 'secret-pass', 'device_name' => 'x'])->assertForbidden();
        $this->postJson('/api/scanner/login', ['email' => $admin->email, 'password' => 'wrong', 'device_name' => 'x'])->assertUnauthorized();
    }

    public function test_requests_without_a_token_are_refused(): void
    {
        $this->getJson('/api/scanner/today')->assertUnauthorized();
        $this->postJson('/api/scanner/scan', ['code' => 'x'])->assertUnauthorized();
    }

    public function test_scan_records_attendance(): void
    {
        Carbon::setTestNow(Carbon::parse('2030-03-04 07:31:00'));
        $token = $this->token();
        $employee = $this->makeEmployee(['firstname' => 'Ana', 'lastname' => 'Reyes']);

        $this->withToken($token)
            ->postJson('/api/scanner/scan', ['code' => EmployeeQr::payload($employee->id)])
            ->assertOk()
            ->assertJson([
                'status' => 'recorded',
                'slot' => 'amin',
                'slot_label' => 'AM in',
                'employee' => ['id' => $employee->id, 'name' => 'Ana Reyes'],
            ]);

        $this->assertDatabaseHas('attendances', ['idemp' => $employee->id, 'amin' => '2030-03-04 07:31:00']);

        $this->withToken($token)->getJson('/api/scanner/today')
            ->assertOk()
            ->assertJsonPath('entries.0.employee.id', $employee->id);
    }

    public function test_forged_and_unknown_codes_are_rejected(): void
    {
        $token = $this->token();
        $employee = $this->makeEmployee();
        $signature = explode(':', EmployeeQr::payload($employee->id))[2];

        $this->withToken($token)->postJson('/api/scanner/scan', ['code' => (string) $employee->id])->assertStatus(422);
        $this->withToken($token)->postJson('/api/scanner/scan', ['code' => 'SMNHS1:' . ($employee->id + 1) . ':' . $signature])->assertStatus(422);
        $this->withToken($token)->postJson('/api/scanner/scan', ['code' => EmployeeQr::payload(9999999)])->assertNotFound();
    }

    public function test_logout_revokes_the_token(): void
    {
        $token = $this->token();

        $this->withToken($token)->postJson('/api/scanner/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/scanner/me')->assertUnauthorized();
    }
}
