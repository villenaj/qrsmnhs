<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Encrypts backup files with BACKUP_KEY (AES-256-GCM). The key is separate from
 * APP_KEY so it can be kept outside the server, e.g. in the school's password
 * manager: without it, an encrypted backup can't be read by anyone.
 */
class BackupCipher
{
    /** Start of an encrypted backup file. */
    public const MAGIC = "SMNHS-BACKUP-ENC1\n";

    public static function hasKey(): bool
    {
        return (bool) config('app.backup_key');
    }

    /** A new key in the form BACKUP_KEY expects. */
    public static function newKey(): string
    {
        return 'base64:' . base64_encode(Encrypter::generateKey('aes-256-gcm'));
    }

    public static function isEncrypted(string $contents): bool
    {
        return str_starts_with($contents, self::MAGIC);
    }

    public static function encrypt(string $contents): string
    {
        return self::MAGIC . self::encrypter()->encryptString($contents);
    }

    public static function decrypt(string $contents): string
    {
        return self::encrypter()->decryptString(substr($contents, strlen(self::MAGIC)));
    }

    private static function encrypter(): Encrypter
    {
        $key = (string) config('app.backup_key');
        if (!$key) {
            throw new RuntimeException('BACKUP_KEY is not set.');
        }
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : false;
        if ($raw === false || strlen($raw) !== 32) {
            throw new RuntimeException('BACKUP_KEY is not a valid key. Make one with: php artisan backup:key');
        }

        return new Encrypter($raw, 'aes-256-gcm');
    }
}
