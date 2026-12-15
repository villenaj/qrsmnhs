<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\User;
use App\Support\BackupCipher;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackupPruneTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir() . '/qrsmnhs-test-' . uniqid() . '.json.gz.enc';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        parent::tearDown();
    }

    public function test_backups_are_encrypted_with_the_backup_key(): void
    {
        config(['app.backup_key' => BackupCipher::newKey()]);
        $employee = $this->makeEmployee(['lastname' => 'Aquino']);

        $this->artisan('backup:export', ['--path' => $this->path])->assertSuccessful();
        $contents = file_get_contents($this->path);
        $this->assertTrue(BackupCipher::isEncrypted($contents));
        $this->assertStringNotContainsString('Aquino', $contents);
        $this->assertStringNotContainsString('Aquino', (string) @gzdecode(substr($contents, strlen(BackupCipher::MAGIC))));

        $employee->delete();
        $this->artisan('backup:import', ['file' => $this->path, '--force' => true])->assertSuccessful();
        $this->assertSame('Aquino', Employee::find($employee->id)->lastname);

        // The wrong key can't read it.
        config(['app.backup_key' => BackupCipher::newKey()]);
        $this->artisan('backup:import', ['file' => $this->path, '--force' => true])->assertFailed();
    }

    public function test_uploading_needs_the_backup_key(): void
    {
        config(['app.backup_key' => null, 'services.cloudinary.url' => 'cloudinary://k:s@demo']);
        $this->artisan('backup:export', ['--upload' => true])->assertFailed();
    }

    public function test_backup_key_command_prints_a_usable_key(): void
    {
        $this->artisan('backup:key')->expectsOutputToContain('base64:')->assertSuccessful();
        config(['app.backup_key' => BackupCipher::newKey()]);
        $this->assertSame('hello', BackupCipher::decrypt(BackupCipher::encrypt('hello')));
    }

    public function test_old_records_are_removed_only_when_asked(): void
    {
        Carbon::setTestNow('2030-06-01 09:00:00');
        config(['app.retention_years' => 5]); // keeps 2025 onwards
        $current = $this->makeEmployee();
        $leaver = $this->makeEmployee(['lastname' => 'Umalis', 'active' => false, 'deactivated_at' => '2023-05-01 00:00:00']);
        $this->makeUser($leaver);
        $recentLeaver = $this->makeEmployee(['active' => false, 'deactivated_at' => '2026-01-01 00:00:00']);
        Attendance::create(['idemp' => $current->id, 'date' => '2024-12-31', 'amin' => '2024-12-31 08:00:00']);
        Attendance::create(['idemp' => $current->id, 'date' => '2025-01-02', 'amin' => '2025-01-02 08:00:00']);
        Attendance::create(['idemp' => $leaver->id, 'date' => '2023-03-01', 'amin' => '2023-03-01 08:00:00']);
        Leave::create(['idemp' => $leaver->id, 'type' => 'Sick leave', 'start_date' => '2023-02-01', 'end_date' => '2023-02-01']);
        Attendance::create(['idemp' => $recentLeaver->id, 'date' => '2025-06-01', 'amin' => '2025-06-01 08:00:00']);

        // A preview by default.
        $this->artisan('records:prune')->expectsOutputToContain('Nothing was removed')->assertSuccessful();
        $this->assertSame(4, Attendance::count());

        $this->artisan('records:prune', ['--force' => true])->assertSuccessful();
        $this->assertSame(['2025-01-02', '2025-06-01'], Attendance::orderBy('date')->pluck('date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all());
        $this->assertSame(0, Leave::count());
        $this->assertNull(Employee::find($leaver->id));
        $this->assertFalse(User::where('idemp', $leaver->id)->exists());
        $this->assertNotNull(Employee::find($recentLeaver->id));
        $this->assertTrue(AuditLog::where('action', 'records.pruned')->exists());
    }

    public function test_pruning_needs_a_retention_period(): void
    {
        config(['app.retention_years' => null]);
        $this->artisan('records:prune', ['--force' => true])->assertFailed();
        $this->artisan('records:prune', ['--before' => now()->subMonths(3)->toDateString(), '--force' => true])->assertFailed();
    }
}
