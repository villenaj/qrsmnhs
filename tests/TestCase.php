<?php

namespace Tests;

use App\Models\Employee;
use App\Models\User;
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

    protected function makeEmployee(array $attributes = []): Employee
    {
        $id = $attributes['id'] ?? self::$nextEmployeeId++;

        $employee = new Employee;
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

    protected function makeUser(Employee $employee, string $role = User::EMPLOYEE, string $password = 'password123', array $attributes = []): User
    {
        $user = new User;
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

    protected function makeAdmin(string $password = 'password123'): User
    {
        $employee = $this->makeEmployee(['position' => 'Administrator']);
        return $this->makeUser($employee, User::ADMIN, $password);
    }

    protected function makeTimekeeper(): User
    {
        return $this->makeUser($this->makeEmployee(), User::TIMEKEEPER);
    }

    /** A scanner device token, as the app gets it after entering a setup code. */
    protected function scannerToken(?\App\Models\ScannerDevice &$device = null): string
    {
        $device = \App\Models\ScannerDevice::create(['name' => 'Gate phone']);
        return $device->createToken('Test phone', ['scanner'])->plainTextToken;
    }

    protected function actingAsAdmin(?User $admin = null): static
    {
        return $this->actingAs($admin ?: $this->makeAdmin());
    }
}
