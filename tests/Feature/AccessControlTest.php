<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public static function adminRoutes(): array
    {
        return [
            ['get', '/'],
            ['get', '/dashboard/recent'],
            ['get', '/dashboard/status'],
            ['get', '/employee'],
            ['get', '/employee/qrcards'],
            ['post', '/acceptMember'],
            ['patch', '/update/1000001'],
            ['delete', '/delete/1000001'],
            ['get', '/attendance/morning'],
            ['get', '/attendance/afternoon'],
            ['get', '/dtr'],
            ['get', '/dtr/1000001'],
            ['get', '/dtr/1000001/print'],
            ['get', '/event'],
            ['get', '/event/eventmodify'],
            ['get', '/event/details/1'],
            ['post', '/savingevent'],
            ['patch', '/updateevent/1'],
            ['delete', '/deleteevent/1'],
        ];
    }

    #[DataProvider('adminRoutes')]
    public function test_guests_are_sent_to_login(string $method, string $uri): void
    {
        $this->$method($uri)->assertRedirect('/login');
    }

    #[DataProvider('adminRoutes')]
    public function test_non_admin_users_are_sent_to_login(string $method, string $uri): void
    {
        $user = $this->makeUser($this->makeEmployee(), 'User');

        $this->actingAs($user)->$method($uri)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_admin_pages_load(): void
    {
        $this->actingAsAdmin();

        foreach (['/', '/employee', '/employee/qrcards', '/attendance/morning', '/attendance/afternoon', '/dtr', '/event', '/event/eventmodify'] as $uri) {
            $this->get($uri)->assertOk();
        }
    }

    public function test_signed_in_admin_is_sent_from_login_to_dashboard(): void
    {
        $this->actingAsAdmin()->get('/login')->assertRedirect('/');
    }
}
