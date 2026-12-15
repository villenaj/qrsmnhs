<?php

namespace Tests;

use App\Models\employee;
use App\Models\user;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends BaseTestCase
{
    private static int $nextEmployeeId = 1000001;

    /**
     * Refuses to run against anything but the throwaway in-memory database:
     * RefreshDatabase wipes whatever database it is pointed at.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']['database.default'];
        $database = $app['config']["database.connections.$connection.database"];
        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new \RuntimeException("Tests must run on the in-memory SQLite database, not {$connection}:{$database}. Check phpunit.xml.");
        }

        return $app;
    }

    protected function makeEmployee(array $attributes = []): employee
    {
        $id = $attributes['id'] ?? self::$nextEmployeeId++;

        $employee = new employee;
        $employee->forceFill(array_merge([
            'id' => $id,
            'firstname' => 'Juan',
            'middlename' => null,
            'lastname' => 'Dela Cruz ' . $id,
            'age' => 35,
            'position' => 'Staff',
            'birthday' => '1990-01-01',
            'startdate' => '2020-06-01',
            'email' => "employee{$id}@smnhs.test",
            'phone' => '09171234567',
            'image' => null,
        ], $attributes));
        $employee->save();

        return $employee;
    }

    protected function makeUser(employee $employee, string $role = 'User', string $password = 'password123', array $attributes = []): user
    {
        $user = new user;
        $user->forceFill(array_merge([
            'username' => 'user' . $employee->id,
            'idemp' => $employee->id,
            'email' => $employee->email,
            'password' => Hash::make($password),
            'role' => $role,
            'email_verified_at' => now(),
        ], $attributes));
        $user->save();

        return $user;
    }

    protected function makeAdmin(string $password = 'password123'): user
    {
        $employee = $this->makeEmployee(['position' => 'Administrator']);
        return $this->makeUser($employee, 'Admin', $password);
    }

    protected function actingAsAdmin(?user $admin = null): static
    {
        return $this->actingAs($admin ?: $this->makeAdmin());
    }
}
