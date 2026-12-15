<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\HasApiTokens;

/**
 * A phone or tablet running the scanner app. An admin adds it on the website,
 * which shows a one-time setup code; the app trades the code for a token.
 */
class ScannerDevice extends Model
{
    use HasApiTokens;

    protected $fillable = ['name', 'created_by'];

    protected function casts(): array
    {
        return [
            'setup_expires_at' => 'datetime',
            'enrolled_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function status(): string
    {
        if ($this->revoked_at) {
            return 'removed';
        }
        if ($this->tokens()->exists()) {
            return 'active';
        }
        if ($this->setup_code_hash && $this->setup_expires_at?->isFuture()) {
            return 'waiting';
        }

        return 'signed out';
    }

    public static function hashCode(string $code): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }
}
