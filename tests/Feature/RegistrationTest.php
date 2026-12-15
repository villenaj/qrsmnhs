<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SetUpAccount;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const SENT = "If that email is on an employee record, we've sent it a link to set up the account. Check your inbox (and spam folder).";

    private function completeUrl($employee): string
    {
        return URL::temporarySignedRoute('signup.complete', now()->addHour(), ['employee' => $employee->id]);
    }

    public function test_employee_gets_a_setup_link_and_creates_their_account(): void
    {
        Notification::fake();
        $employee = $this->makeEmployee();

        $this->from('/signup')->post('/signup', ['email' => $employee->email])->assertRedirect('/signup')->assertSessionHas('status', self::SENT);
        Notification::assertSentTo($employee, SetUpAccount::class);

        $url = $this->completeUrl($employee);
        $this->get($url)->assertOk()->assertSee($employee->email);
        $this->post($url, ['username' => 'juan', 'password' => 'password123', 'password_confirmation' => 'password123'])->assertRedirect('/my/dtr');

        $user = User::find('juan');
        $this->assertSame(User::EMPLOYEE, $user->role);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertAuthenticatedAs($user);
    }

    public function test_administrator_employee_gets_admin_role(): void
    {
        $employee = $this->makeEmployee(['position' => 'Administrator']);

        $this->post($this->completeUrl($employee), ['username' => 'boss', 'password' => 'password123', 'password_confirmation' => 'password123'])->assertRedirect('/');
        $this->assertSame(User::ADMIN, User::find('boss')->role);
    }

    public function test_answer_is_the_same_for_unknown_and_registered_emails(): void
    {
        Notification::fake();
        $registered = $this->makeUser($this->makeEmployee());
        $inactive = $this->makeEmployee(['active' => false]);

        foreach (['nobody@example.com', $registered->email, $inactive->email] as $email) {
            $this->from('/signup')->post('/signup', ['email' => $email])->assertSessionHas('status', self::SENT);
        }

        Notification::assertNotSentTo($inactive, SetUpAccount::class);
        // Someone already registered is sent a password reset link instead.
        Notification::assertSentTo($registered, ResetPassword::class);
        $this->assertSame(1, User::count());
    }

    public function test_setup_link_must_be_signed_and_unexpired(): void
    {
        $employee = $this->makeEmployee();

        $this->get('/signup/complete/' . $employee->id)->assertForbidden();
        $this->post('/signup/complete/' . $employee->id, ['username' => 'x', 'password' => 'password123', 'password_confirmation' => 'password123'])->assertForbidden();

        $expired = URL::temporarySignedRoute('signup.complete', now()->subMinute(), ['employee' => $employee->id]);
        $this->get($expired)->assertForbidden();

        $other = $this->makeEmployee();
        $forged = str_replace('/' . $employee->id . '?', '/' . $other->id . '?', $this->completeUrl($employee));
        $this->get($forged)->assertForbidden();

        $this->assertSame(0, User::count());
    }

    public function test_setup_link_cannot_make_a_second_account(): void
    {
        $employee = $this->makeEmployee();
        $this->makeUser($employee);

        $this->post($this->completeUrl($employee), ['username' => 'second', 'password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertRedirect('/login');
        $this->assertNull(User::find('second'));
    }

    public function test_username_must_be_unique_and_password_confirmed(): void
    {
        $this->makeUser($this->makeEmployee(), User::EMPLOYEE, 'password123', ['username' => 'taken']);
        $employee = $this->makeEmployee();

        $this->post($this->completeUrl($employee), ['username' => 'taken', 'password' => 'password123', 'password_confirmation' => 'different'])
            ->assertSessionHasErrors(['username', 'password']);
    }

    public function test_older_unconfirmed_accounts_can_still_confirm_their_email(): void
    {
        Notification::fake();
        $user = $this->makeUser($this->makeEmployee(), User::EMPLOYEE, 'password123', ['email_verified_at' => null]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password123'])->assertSessionHasErrors('email')->assertSessionHas('can_resend');
        $this->post('/email/resend', ['email' => $user->email]);
        Notification::assertSentTo($user, VerifyEmail::class);

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->username, 'hash' => sha1($user->email)]);
        $this->get($url)->assertRedirect('/login');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $bad = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->username, 'hash' => sha1('other@example.com')]);
        $this->get($bad)->assertForbidden();
    }
}
