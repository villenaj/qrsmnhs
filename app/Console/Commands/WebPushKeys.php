<?php

namespace App\Console\Commands;

use App\Support\WebPushSender;
use Illuminate\Console\Command;

/** Makes the key pair phone notifications are signed with. */
class WebPushKeys extends Command
{
    protected $signature = 'webpush:keys';

    protected $description = 'Make the VAPID keys for phone notifications';

    public function handle(): int
    {
        $keys = WebPushSender::newKeys();

        $this->line('Add these to the server\'s settings (on Heroku: Settings → Config Vars):');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY=' . $keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY=' . $keys['privateKey']);
        $this->newLine();
        $this->comment('Make them once. New keys stop every phone that already turned notifications on until it turns them on again.');

        return self::SUCCESS;
    }
}
