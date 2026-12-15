<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Creates an administrator account (employee record + login).
 *
 * Needed for the first admin on a new database: only admins can add employees,
 * and registering needs an employee record, so someone has to start it here.
 * With --reset it also sets a new password for an existing account and resets
 * its two-step sign-in (for an administrator who lost their phone).
 */
class CreateAdmin extends Command
{
    protected $signature = 'admin:create
        {--email= : Login email}
        {--password= : Password, at least 8 characters (asked for if left out)}
        {--first=System : First name for a new Employee record}
        {--last=Administrator : Last name for a new Employee record}
        {--id= : 7-digit employee ID for a new Employee record (next free ID if left out)}
        {--username= : Login username (taken from the email if left out)}
        {--promote : Make an existing non-administrator employee an Administrator}
        {--reset : Set a new password (and reset two-step sign-in) if this email already has a login}';

    protected $description = 'Create an administrator account (use for the first admin on a new database)';

    public function handle(): int
    {
        $email = $this->option('email') ?: $this->ask('Email');
        $password = $this->option('password') ?: $this->secret('Password (at least 8 characters)');

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => 'required|email', 'password' => 'required|string|min:8'],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }
            return self::FAILURE;
        }

        $employee = Employee::where('email', $email)->first();
        $user = User::where('email', $email)->first();

        if ($employee && $employee->position !== 'Administrator' && !$this->option('promote')) {
            $this->error("{$employee->firstname} {$employee->lastname} ({$email}) is a {$employee->position}, not an Administrator.");
            $this->line('Run again with --promote to make them an Administrator.');
            return self::FAILURE;
        }

        if ($user && !$this->option('reset')) {
            $this->error("{$email} already has a login (username \"{$user->username}\").");
            $this->line('Run again with --reset to set a new password for it.');
            return self::FAILURE;
        }

        $username = $user->username ?? ($this->option('username') ?: $this->freeUsername($email));
        if (!$user && User::where('username', $username)->exists()) {
            $this->error("Username \"{$username}\" is already taken. Choose another with --username.");
            return self::FAILURE;
        }

        DB::transaction(function () use (&$employee, &$user, $email, $password, $username) {
            if (!$employee) {
                $employee = new Employee;
                $employee->id = $this->option('id') ?: $this->nextEmployeeId();
                $employee->firstname = $this->option('first');
                $employee->middlename = null;
                $employee->lastname = $this->option('last');
                $employee->email = $email;
                // Placeholders: edit these on the Employees page after signing in.
                $employee->age = 0;
                $employee->birthday = '1970-01-01';
                $employee->startdate = now()->toDateString();
                $employee->phone = '00000000000';
            }
            $employee->position = 'Administrator';
            $employee->save();

            if (!$user) {
                $user = new User;
                $user->username = $username;
                $user->idemp = $employee->id;
                $user->email = $email;
            }
            $user->password = Hash::make($password);
            $user->role = \App\Models\User::ADMIN;
            $user->email_verified_at ??= now();
            if ($user->exists && $user->hasTwoFactor()) {
                // Whoever can run this has the server: they set it up again after signing in.
                $user->clearTwoFactor();
            }
            $user->save();
        });

        $this->info("Administrator ready: {$email} (username \"{$user->username}\", employee ID {$employee->id}).");
        if ($employee->wasRecentlyCreated) {
            $this->line('A new Employee record was created with placeholder age, birthday and phone. Update it on the Employees page.');
        }

        return self::SUCCESS;
    }

    private function nextEmployeeId(): int
    {
        return max((int) Employee::max('id') + 1, 1000001);
    }

    private function freeUsername(string $email): string
    {
        $base = preg_replace('/[^A-Za-z0-9._-]/', '', strstr($email, '@', true)) ?: 'admin';
        $name = $base;
        for ($i = 2; User::where('username', $name)->exists(); $i++) {
            $name = $base . $i;
        }
        return $name;
    }
}
