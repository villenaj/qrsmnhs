<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_sign_in_with_email_then_password(): void
    {
        $admin = $this->makeAdmin('secret-pass');

        $this->post('/checkEmail', ['email' => $admin->email])->assertRedirect('/login');
        $this->get('/login')->assertSee('Password');

        $this->post('/userAuth', ['email' => $admin->email, 'password' => 'secret-pass'])->assertRedirect('/');
        $this->get('/')->assertOk();
    }

    public function test_wrong_password_is_refused(): void
    {
        $admin = $this->makeAdmin('secret-pass');

        $this->post('/userAuth', ['email' => $admin->email, 'password' => 'wrong'])->assertRedirect('/login');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_non_admin_cannot_sign_in_even_by_posting_directly(): void
    {
        $user = $this->makeUser($this->makeEmployee(), 'User', 'secret-pass');

        $this->post('/userAuth', ['email' => $user->email, 'password' => 'secret-pass'])->assertRedirect('/login');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_unknown_email_is_refused(): void
    {
        $this->post('/checkEmail', ['email' => 'nobody@smnhs.test'])->assertRedirect('/login');
        $this->get('/login')->assertSee('Email does not exist');
    }

    public function test_employee_without_login_is_sent_to_registration(): void
    {
        $employee = $this->makeEmployee();

        $this->post('/checkEmail', ['email' => $employee->email])->assertRedirect('/signup');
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
