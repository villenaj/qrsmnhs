<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function code(string $secret): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    /** Sets up two-step sign-in through the settings page; returns the secret. */
    private function setUpTwoFactor(): string
    {
        $this->post('/account/two-factor/start')->assertRedirect('/account/two-factor');
        $secret = session('two_factor.setup');
        $this->get('/account/two-factor')->assertSee('Scan this with the authenticator app')->assertSee('<svg', false);
        $this->post('/account/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/account/two-factor/confirm', ['code' => $this->code($secret)])->assertRedirect('/account/two-factor');

        return $secret;
    }

    public function test_setting_up_and_signing_in_with_a_code(): void
    {
        $user = $this->makeUser($this->makeEmployee(), User::TIMEKEEPER, 'secret123');
        $this->actingAs($user);
        $secret = $this->setUpTwoFactor();
        $codes = session('two_factor.codes');
        $this->assertCount(8, $codes);
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->assertNotSame($secret, \DB::table('users')->where('username', $user->username)->value('two_factor_secret'), 'stored encrypted');
        $this->post('/logout');

        // The password alone doesn't sign in.
        $this->post('/login', ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/login/two-factor');
        $this->assertGuest();
        $this->get('/')->assertRedirect('/login');

        $this->post('/login/two-factor', ['code' => '123456'])->assertSessionHasErrors('code');
        // The code just used to confirm setup can't be used again.
        $this->post('/login/two-factor', ['code' => $this->code($secret)])->assertSessionHasErrors('code');
        $this->assertGuest();

        // A recovery code works, once.
        $this->post('/login/two-factor', ['code' => $codes[0]])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);
        $this->post('/logout');

        $this->post('/login', ['email' => $user->email, 'password' => 'secret123']);
        $this->post('/login/two-factor', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_code_step_expires_and_needs_the_password_first(): void
    {
        $this->get('/login/two-factor')->assertRedirect('/login');
        $this->post('/login/two-factor', ['code' => '123456'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_admins_must_set_it_up_before_using_the_site(): void
    {
        config(['auth.two_factor.required_roles' => [User::ADMIN]]);
        $admin = $this->makeAdmin();
        $this->actingAs($admin);

        $this->get('/')->assertRedirect('/account/two-factor');
        $this->get('/employee')->assertRedirect('/account/two-factor');
        $this->get('/account/two-factor')->assertOk()->assertSee('Your role needs it');

        $this->setUpTwoFactor();
        $this->get('/')->assertOk();

        // And can't turn it off.
        $this->post('/account/two-factor/disable', ['password' => 'password123'])->assertSessionHasErrors('password');
        $this->assertTrue($admin->fresh()->hasTwoFactor());

        // Other roles aren't forced.
        $this->actingAs($this->makeTimekeeper())->get('/')->assertOk();
    }

    public function test_others_can_turn_it_off_with_their_password(): void
    {
        $user = $this->makeUser($this->makeEmployee(), User::EMPLOYEE);
        $this->actingAs($user);
        $this->setUpTwoFactor();

        $this->post('/account/two-factor/disable', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/account/two-factor/disable', ['password' => 'password123'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertTrue(AuditLog::where('action', 'user.two_factor_off')->exists());
    }

    public function test_an_admin_resets_it_for_someone_who_lost_their_phone(): void
    {
        $user = $this->makeUser($this->makeEmployee(), User::TIMEKEEPER);
        $this->actingAs($user);
        $this->setUpTwoFactor();

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get('/users')->assertSee('Two-step sign-in on');
        $this->post("/users/{$user->username}/reset-two-factor")->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertTrue(AuditLog::where('action', 'user.two_factor_reset')->exists());

        // From the command line too, for an administrator locked out.
        $this->actingAs($admin);
        $this->setUpTwoFactor();
        $this->artisan('admin:create', ['--email' => $admin->email, '--password' => 'newpassword1', '--reset' => true])->assertSuccessful();
        $this->assertFalse($admin->fresh()->hasTwoFactor());
    }
}
