<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    /** Admins and timekeepers. */
    public static function staffRoutes(): array
    {
        return [
            ['get', '/'],
            ['get', '/dashboard/recent'],
            ['get', '/dashboard/status'],
            ['get', '/employee'],
            ['get', '/attendance/morning'],
            ['get', '/attendance/afternoon'],
            ['get', '/dtr'],
            ['get', '/dtr/1000001'],
            ['get', '/dtr/1000001/print'],
            ['post', '/dtr/1000001/correct'],
            ['post', '/dtr/1000001/verify'],
            ['post', '/dtr/1000001/unverify'],
            ['post', '/dtr/1000001/leave'],
            ['delete', '/leave/1'],
            ['get', '/holidays'],
            ['post', '/holidays'],
            ['delete', '/holidays/1'],
            ['get', '/event'],
            ['get', '/event/eventmodify'],
            ['post', '/savingevent'],
            ['patch', '/updateevent/1'],
            ['delete', '/deleteevent/1'],
        ];
    }

    /** Admins only. */
    public static function adminRoutes(): array
    {
        return [
            ['get', '/employee/qrcards'],
            ['post', '/acceptMember'],
            ['patch', '/update/1000001'],
            ['post', '/employee/1000001/deactivate'],
            ['post', '/employee/1000001/reactivate'],
            ['post', '/employee/1000001/replace-card'],
            ['delete', '/delete/1000001'],
            ['get', '/schedules'],
            ['post', '/schedules'],
            ['patch', '/schedules/1'],
            ['delete', '/schedules/1'],
            ['get', '/users'],
            ['patch', '/users/someone'],
            ['get', '/devices'],
            ['post', '/devices'],
            ['post', '/devices/1/code'],
            ['post', '/devices/1/revoke'],
            ['get', '/history'],
        ];
    }

    public static function allProtectedRoutes(): array
    {
        return array_merge(self::staffRoutes(), self::adminRoutes(), [['get', '/my/dtr'], ['get', '/account/password']]);
    }

    #[DataProvider('allProtectedRoutes')]
    public function test_guests_are_sent_to_login(string $method, string $uri): void
    {
        $this->$method($uri)->assertRedirect('/login');
    }

    #[DataProvider('staffRoutes')]
    public function test_employees_cannot_use_staff_pages(string $method, string $uri): void
    {
        $user = $this->makeUser($this->makeEmployee(), User::EMPLOYEE);
        $this->actingAs($user)->$method($uri)->assertForbidden();
    }

    #[DataProvider('adminRoutes')]
    public function test_timekeepers_cannot_use_admin_pages(string $method, string $uri): void
    {
        $this->actingAs($this->makeTimekeeper())->$method($uri)->assertForbidden();
    }

    public function test_admin_pages_load(): void
    {
        $this->actingAsAdmin();

        foreach (['/', '/employee', '/employee?show=inactive', '/employee/qrcards', '/attendance/morning', '/attendance/afternoon', '/dtr', '/holidays',
            '/event', '/event/eventmodify', '/schedules', '/users', '/devices', '/history', '/my/dtr', '/account/password', '/privacy'] as $uri) {
            $this->get($uri)->assertOk();
        }
    }

    public function test_timekeeper_pages_load_and_menu_matches_role(): void
    {
        $this->actingAs($this->makeTimekeeper());

        foreach (['/', '/employee', '/attendance/morning', '/dtr', '/holidays', '/event', '/my/dtr'] as $uri) {
            $this->get($uri)->assertOk();
        }
        $this->get('/')->assertSee('Holidays')->assertDontSee('Scanner devices')->assertDontSee('Add employee');
    }

    public function test_employee_sees_only_their_own_dtr(): void
    {
        $user = $this->makeUser($this->makeEmployee(['firstname' => 'Liza']), User::EMPLOYEE);

        $this->actingAs($user)->get('/my/dtr')->assertOk()->assertSee('Liza')->assertDontSee('Daily time records');
        $this->get('/login')->assertRedirect('/my/dtr');
    }

    public function test_signed_in_admin_is_sent_from_login_to_dashboard(): void
    {
        $this->actingAsAdmin()->get('/login')->assertRedirect('/');
    }

    public function test_disabled_login_or_deactivated_employee_is_signed_out(): void
    {
        $admin = $this->makeAdmin();
        $admin->forceFill(['disabled_at' => now()])->save();
        $this->actingAs($admin)->get('/')->assertRedirect('/login');
        $this->assertGuest();

        $other = $this->makeAdmin();
        $other->employee->forceFill(['active' => false])->save();
        $this->actingAs($other)->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }
}
