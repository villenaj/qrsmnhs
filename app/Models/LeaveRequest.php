<?php

namespace App\Models;

use App\Models\Concerns\PlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Leave or official business an employee asked for. A timekeeper or admin
 * approves it (which adds it to the DTR as a Leave) or rejects it.
 */
class LeaveRequest extends Model
{
    use PlainDates;

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';

    protected array $plainDates = ['start_date', 'end_date'];

    protected $fillable = ['idemp', 'type', 'start_date', 'end_date', 'half', 'reason'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'idemp', 'id');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** e.g. "Mar 4, 2030 – Mar 6, 2030" or "Mar 4, 2030 (AM only)". */
    public function span(): string
    {
        $text = $this->start_date->format('M j, Y');
        if (!$this->start_date->eq($this->end_date)) {
            $text .= ' – ' . $this->end_date->format('M j, Y');
        }
        if ($this->half) {
            $text .= ' (' . strtoupper($this->half) . ' only)';
        }

        return $text;
    }

    public static function pendingCount(): int
    {
        return self::where('status', self::PENDING)->count();
    }
}
