<?php

namespace Tests\Feature;

use App\Models\user;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email, string $username = 'newuser'): \Illuminate\Testing\TestResponse
    {
        return $this->from('/signup')->post('/acceptRegistration', [
            'username' => $username,
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
    }

    public function test_employee_can_register(): void
    {
        $employee = $this->makeEmployee();

        $this->register($employee->email);

        $this->assertDatabaseHas('users', ['email' => $employee->email, 'idemp' => $employee->id, 'role' => 'User']);
    }

    public function test_administrator_employee_gets_admin_role(): void
    {
        $employee = $this->makeEmployee(['position' => 'Administrator']);

        $this->register($employee->email);

        $this->assertDatabaseHas('users', ['email' => $employee->email, 'role' => 'Admin']);
    }

    public function test_unknown_email_cannot_register(): void
    {
        $this->register('stranger@smnhs.test')->assertRedirect('/signup');

        $this->assertSame(0, user::count());
    }

    public function test_email_with_existing_login_cannot_register_again(): void
    {
        $employee = $this->makeEmployee(['position' => 'Administrator']);
        $this->makeUser($employee, 'Admin');

        $this->register($employee->email, 'second')->assertRedirect('/signup');

        $this->assertSame(1, user::where('email', $employee->email)->count());
    }

    public function test_new_account_must_confirm_email_before_signing_in(): void
    {
        Notification::fake();
        $employee = $this->makeEmployee(['position' => 'Administrator']);

        $this->register($employee->email, 'newadmin')->assertRedirect('/login');
        $user = user::find('newadmin');
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);

        // Correct password, but not confirmed yet.
        $this->post('/userAuth', ['email' => $employee->email, 'password' => 'password123'])->assertRedirect('/login');
        $this->assertGuest();

        // The scanner app refuses it too.
        $this->postJson('/api/scanner/login', ['email' => $employee->email, 'password' => 'password123', 'device_name' => 'x'])->assertForbidden();

        // Open the link from the email.
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => 'newadmin', 'hash' => sha1($employee->email)]);
        $this->get($link)->assertRedirect('/login');
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->post('/userAuth', ['email' => $employee->email, 'password' => 'password123'])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_tampered_confirmation_links_are_refused(): void
    {
        $user = $this->makeUser($this->makeEmployee(), 'User', 'password123', ['email_verified_at' => null]);

        // Unsigned
        $this->get("/email/verify/{$user->username}/" . sha1($user->email))->assertForbidden();
        // Signed, but for a different email
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->username, 'hash' => sha1('other@x.test')]))->assertForbidden();

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_confirmation_link_can_be_resent(): void
    {
        Notification::fake();
        $user = $this->makeUser($this->makeEmployee(), 'User', 'password123', ['email_verified_at' => null]);

        $this->post('/email/resend', ['email' => $user->email])->assertRedirect('/login');

        Notification::assertSentTo($user, VerifyEmail::class);
    }
}
