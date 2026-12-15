<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgotten_password_can_be_reset_by_email(): void
    {
        Notification::fake();
        $admin = $this->makeAdmin('old-password');

        $this->get('/forgot-password')->assertOk();
        $this->post('/forgot-password', ['email' => $admin->email])->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($admin, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;
            return true;
        });

        $this->get("/reset-password/{$token}?email={$admin->email}")->assertOk()->assertSee($admin->email);
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $admin->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect('/login');

        $this->assertTrue(Hash::check('brand-new-pass', $admin->fresh()->password));
    }

    public function test_reset_request_does_not_reveal_whether_an_account_exists(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'nobody@smnhs.test'])->assertSessionHas('status')->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_wrong_reset_token_is_refused(): void
    {
        $admin = $this->makeAdmin('old-password');

        $this->post('/reset-password', [
            'token' => 'made-up',
            'email' => $admin->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-password', $admin->fresh()->password));
    }

    public function test_signed_in_admin_can_change_password(): void
    {
        $admin = $this->makeAdmin('old-password');

        $this->actingAs($admin)->get('/account/password')->assertOk();

        $this->post('/account/password', [
            'current_password' => 'wrong',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertSessionHasErrors('current_password');

        $this->post('/account/password', [
            'current_password' => 'old-password',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('brand-new-pass', User::find($admin->username)->password));
    }
}
