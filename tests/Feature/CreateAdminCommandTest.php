<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_employee_and_admin_login(): void
    {
        $this->artisan('admin:create', ['--email' => 'head@smnhs.test', '--password' => 'long-enough'])->assertSuccessful();

        $this->assertDatabaseHas('employees', ['email' => 'head@smnhs.test', 'position' => 'Administrator', 'id' => 1000001]);
        $user = User::where('email', 'head@smnhs.test')->first();
        $this->assertSame('Admin', $user->role);
        $this->assertSame(1000001, (int) $user->idemp);
        $this->assertTrue(Hash::check('long-enough', $user->password));
    }

    public function test_refuses_existing_login_without_reset(): void
    {
        $this->artisan('admin:create', ['--email' => 'head@smnhs.test', '--password' => 'long-enough'])->assertSuccessful();
        $this->artisan('admin:create', ['--email' => 'head@smnhs.test', '--password' => 'another-one'])->assertFailed();
        $this->artisan('admin:create', ['--email' => 'head@smnhs.test', '--password' => 'another-one', '--reset' => true])->assertSuccessful();

        $this->assertTrue(Hash::check('another-one', User::where('email', 'head@smnhs.test')->first()->password));
    }

    public function test_refuses_short_password(): void
    {
        $this->artisan('admin:create', ['--email' => 'head@smnhs.test', '--password' => 'short'])->assertFailed();
    }

    public function test_promote_needed_for_non_admin_employee(): void
    {
        $employee = $this->makeEmployee(['position' => 'Staff']);

        $this->artisan('admin:create', ['--email' => $employee->email, '--password' => 'long-enough'])->assertFailed();
        $this->artisan('admin:create', ['--email' => $employee->email, '--password' => 'long-enough', '--promote' => true])->assertSuccessful();

        $this->assertSame('Administrator', $employee->fresh()->position);
    }
}
