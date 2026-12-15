<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_signs_in_with_email_and_password(): void
    {
        $admin = $this->makeAdmin('secret123');

        $this->post('/login', ['email' => $admin->email, 'password' => 'secret123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_employee_signs_in_to_their_dtr(): void
    {
        $user = $this->makeUser($this->makeEmployee(), User::EMPLOYEE, 'secret123');

        $this->post('/login', ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/my/dtr');
    }

    public function test_answers_do_not_reveal_which_emails_exist(): void
    {
        $admin = $this->makeAdmin('secret123');
        $employeeWithoutLogin = $this->makeEmployee();

        $wrongPassword = $this->from('/login')->post('/login', ['email' => $admin->email, 'password' => 'nope'])->assertRedirect('/login');
        $noAccount = $this->from('/login')->post('/login', ['email' => $employeeWithoutLogin->email, 'password' => 'nope']);
        $stranger = $this->from('/login')->post('/login', ['email' => 'nobody@example.com', 'password' => 'nope']);

        $message = "That email and password don't match an account.";
        foreach ([$wrongPassword, $noAccount, $stranger] as $response) {
            $response->assertSessionHasErrors(['email' => $message]);
        }
        $this->assertGuest();
    }

    public function test_disabled_login_cannot_sign_in(): void
    {
        $user = $this->makeUser($this->makeEmployee(), User::EMPLOYEE, 'secret123', ['disabled_at' => now()]);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_employee_cannot_sign_in(): void
    {
        $user = $this->makeUser($this->makeEmployee(['active' => false]), User::ADMIN, 'secret123');

        $this->post('/login', ['email' => $user->email, 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_logout_ends_the_session(): void
    {
        $this->actingAsAdmin()->post('/logout')->assertRedirect('/login');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_logout_needs_a_form_post(): void
    {
        // A link or image on another site can't sign the administrator out.
        $this->actingAsAdmin()->get('/logout')->assertMethodNotAllowed();
    }
}
