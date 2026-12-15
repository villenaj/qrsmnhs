<?php

namespace App\Console\Commands;

use App\Support\Audit;
use App\Support\BackupCipher;
use Cloudinary\Cloudinary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Writes every table to one gzipped JSON file. With --upload, also stores it in
 * Cloudinary as a private file, so a copy exists away from the database server.
 *
 * With BACKUP_KEY set the file is encrypted (.json.gz.enc); uploading needs it.
 *
 * On Heroku, schedule it daily with Heroku Scheduler:  php artisan backup:export --upload
 */
class BackupExport extends Command
{
    /** In restore order: a table comes after the tables it refers to. */
    public const TABLES = [
        'schedules', 'employees', 'students', 'users', 'attendances', 'student_scans', 'events', 'holidays', 'leaves', 'leave_requests',
        'dtr_signoffs', 'scanner_devices', 'scan_logs', 'push_subscriptions', 'audit_logs',
    ];

    protected $signature = 'backup:export
        {--path= : Where to write the file (default: storage/app/backups/backup-<date>.json.gz)}
        {--upload : Also upload it to Cloudinary (needs CLOUDINARY_URL)}
        {--keep=30 : Delete local backups older than this many days (0 keeps all)}';

    protected $description = 'Back up all attendance data to a file';

    public function handle(): int
    {
        $data = ['app' => config('app.name'), 'created_at' => now()->toIso8601String(), 'tables' => []];
        foreach (self::TABLES as $table) {
            $data['tables'][$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        $encrypt = BackupCipher::hasKey();
        if ($this->option('upload') && !$encrypt) {
            $this->error('Set BACKUP_KEY first (php artisan backup:key): backups are only uploaded encrypted.');
            return self::FAILURE;
        }

        $path = $this->option('path') ?: storage_path('app/backups/backup-' . now()->format('Y-m-d-His') . '.json.gz' . ($encrypt ? '.enc' : ''));
        @mkdir(dirname($path), 0700, true);
        $contents = gzencode(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 9);
        file_put_contents($path, $encrypt ? BackupCipher::encrypt($contents) : $contents);
        @chmod($path, 0600);

        $counts = collect($data['tables'])->map(fn ($rows) => count($rows));
        $this->info('Backed up ' . $counts->sum() . " rows to $path");
        $this->line($counts->map(fn ($n, $t) => "  $t: $n")->join("\n"));
        if (!$encrypt) {
            $this->warn('Not encrypted: BACKUP_KEY is not set. The file holds personal data; keep it private.');
        }

        if ($this->option('upload')) {
            if (!config('services.cloudinary.url')) {
                $this->error('CLOUDINARY_URL is not set, so the backup was not uploaded.');
                return self::FAILURE;
            }
            $result = (new Cloudinary(config('services.cloudinary.url')))->uploadApi()->upload($path, [
                'resource_type' => 'raw',
                'type' => 'private',
                'folder' => 'smnhs/backups',
                'public_id' => basename($path),
            ]);
            $this->info('Uploaded to Cloudinary: ' . ($result['public_id'] ?? basename($path)));
        }

        $keep = (int) $this->option('keep');
        if ($keep > 0 && !$this->option('path')) {
            foreach (glob(storage_path('app/backups/backup-*.json.gz*')) as $old) {
                if (filemtime($old) < now()->subDays($keep)->getTimestamp()) {
                    unlink($old);
                }
            }
        }

        Audit::record('backup.exported', 'Backed up ' . $counts->sum() . ' rows' . ($this->option('upload') ? ' and uploaded the copy' : ''));

        return self::SUCCESS;
    }
}
