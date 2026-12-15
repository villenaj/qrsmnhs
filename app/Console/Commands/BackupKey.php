<?php

namespace App\Console\Commands;

use App\Support\BackupCipher;
use Illuminate\Console\Command;

/** Prints a new key for BACKUP_KEY. It isn't saved anywhere: that's up to you. */
class BackupKey extends Command
{
    protected $signature = 'backup:key';

    protected $description = 'Make a new key for encrypting backups (BACKUP_KEY)';

    public function handle(): int
    {
        $this->line(BackupCipher::newKey());
        $this->newLine();
        $this->line('Set it as BACKUP_KEY on the server, and keep a copy somewhere safe away from the server,');
        $this->line('such as the school\'s password manager. Without the key, encrypted backups can\'t be restored.');
        $this->warn('Changing the key later doesn\'t affect old backups: keep old keys for as long as you keep their backups.');

        return self::SUCCESS;
    }
}
