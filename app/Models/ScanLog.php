<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every scan a device sent, kept for checking and for undoing an accidental scan. */
class ScanLog extends Model
{
    protected $fillable = ['scanner_device_id', 'idemp', 'client_id', 'status', 'slot', 'attendance_id', 'scanned_at', 'offline', 'response'];

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
            'undone_at' => 'datetime',
            'offline' => 'boolean',
            'response' => 'array',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(ScannerDevice::class, 'scanner_device_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'idemp', 'id');
    }
}
