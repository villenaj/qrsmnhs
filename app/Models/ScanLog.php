<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every scan a device sent, kept for checking and for undoing an accidental scan. */
class ScanLog extends Model
{
    /** A phone clock further off than this is corrected, and the scan is flagged. */
    public const CLOCK_TOLERANCE_SECONDS = 120;

    /** A saved scan sent this long after it was made is flagged for checking. */
    public const LATE_SEND_MINUTES = 60;

    protected $fillable = [
        'scanner_device_id', 'idemp', 'student_id', 'client_id', 'status', 'slot', 'attendance_id', 'student_scan_id',
        'scanned_at', 'device_time', 'clock_offset', 'offline', 'response',
    ];

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
            'device_time' => 'datetime',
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

    /** Minutes between the scan and the server receiving it. */
    public function sendDelayMinutes(): int
    {
        return max(0, (int) floor($this->scanned_at->diffInMinutes($this->created_at)));
    }

    public function clockWasOff(): bool
    {
        return $this->clock_offset !== null && abs($this->clock_offset) > self::CLOCK_TOLERANCE_SECONDS;
    }

    /**
     * Why a saved scan deserves a second look before the month is verified, or [] if it doesn't.
     *
     * @return string[]
     */
    public function concerns(): array
    {
        if (!$this->offline) {
            return [];
        }

        $concerns = [];
        if ($this->clock_offset === null) {
            $concerns[] = 'the phone\'s clock could not be checked (old app version)';
        } elseif ($this->clockWasOff()) {
            $minutes = (int) round(abs($this->clock_offset) / 60);
            $concerns[] = 'the phone\'s clock was ' . ($minutes ?: 1) . ' min ' . ($this->clock_offset > 0 ? 'behind' : 'ahead') . '; the time was corrected';
        }
        if ($this->sendDelayMinutes() >= self::LATE_SEND_MINUTES) {
            $concerns[] = 'it was sent ' . self::duration($this->sendDelayMinutes()) . ' after the scan';
        }

        return $concerns;
    }

    /** One line describing a saved scan, for the DTR. */
    public function note(): string
    {
        $text = 'Saved on ' . ($this->device?->name ?? 'a removed device') . ' while offline at ' . $this->scanned_at->format('g:i A')
            . ', received ' . $this->created_at->format('M j, g:i A');
        $concerns = $this->concerns();

        return $text . ($concerns ? '. Check: ' . implode('; ', $concerns) . '.' : '.');
    }

    private static function duration(int $minutes): string
    {
        if ($minutes < 60) {
            return "$minutes min";
        }
        $hours = intdiv($minutes, 60);

        return $hours . ' h' . ($minutes % 60 ? ' ' . ($minutes % 60) . ' min' : '');
    }
}
