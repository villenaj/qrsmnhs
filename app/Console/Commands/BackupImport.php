<?php

namespace App\Console\Commands;

use App\Support\Audit;
use App\Support\BackupCipher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restores a file made by backup:export, replacing what is in the database.
 */
class BackupImport extends Command
{
    protected $signature = 'backup:import {file : The .json.gz or .json.gz.enc file from backup:export} {--force : Don\'t ask for confirmation}';

    protected $description = 'Restore attendance data from a backup file (replaces current data)';

    public function handle(): int
    {
        $file = $this->argument('file');
        if (!is_readable($file)) {
            $this->error("Can't read $file");
            return self::FAILURE;
        }

        $contents = file_get_contents($file);
        if (BackupCipher::isEncrypted($contents)) {
            try {
                $contents = BackupCipher::decrypt($contents);
            } catch (\Throwable $e) {
                $this->error('Can\'t decrypt this backup: set BACKUP_KEY to the key it was made with. (' . $e->getMessage() . ')');
                return self::FAILURE;
            }
        }

        $data = json_decode(@gzdecode($contents) ?: '', true);
        if (!is_array($data) || !isset($data['tables'])) {
            $this->error('That is not a backup made by backup:export.');
            return self::FAILURE;
        }

        $this->warn("This replaces everything in the database with the backup from {$data['created_at']}.");
        if (!$this->option('force') && !$this->confirm('Continue?')) {
            return self::FAILURE;
        }

        $tables = array_values(array_intersect(BackupExport::TABLES, array_keys($data['tables'])));

        Schema::withoutForeignKeyConstraints(function () use ($tables, $data) {
            DB::transaction(function () use ($tables, $data) {
                foreach (array_reverse($tables) as $table) {
                    DB::table($table)->delete();
                }
                foreach ($tables as $table) {
                    foreach (array_chunk($data['tables'][$table], 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            });
        });

        // Sign out every scanner: their tokens weren't part of the backup.
        DB::table('personal_access_tokens')->delete();

        $rows = collect($tables)->sum(fn ($t) => count($data['tables'][$t]));
        Audit::record('backup.restored', "Restored $rows rows from the backup made {$data['created_at']}");
        $this->info("Restored $rows rows. Scanner devices need a new setup code (Scanner devices → New code).");

        return self::SUCCESS;
    }
}
