<?php

namespace App\Models;

use App\Models\Concerns\PlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One gate scan of a learner: an arrival (in) or a departure (out). */
class StudentScan extends Model
{
    use PlainDates;

    public const IN = 'in';
    public const OUT = 'out';

    protected array $plainDates = ['date'];

    protected $fillable = ['student_id', 'date', 'scanned_at', 'direction'];

    protected function casts(): array
    {
        return ['scanned_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public static function label(string $direction): string
    {
        return $direction === self::IN ? 'Arrived' : 'Left';
    }
}
