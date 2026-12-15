<?php

namespace App\Models;

use App\Models\Concerns\PlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Approved leave or official business: those days aren't absences. half = null, 'am' or 'pm'. */
class Leave extends Model
{
    use PlainDates;

    protected array $plainDates = ['start_date', 'end_date'];

    public const TYPES = [
        'Vacation leave',
        'Sick leave',
        'Special privilege leave',
        'Maternity / paternity leave',
        'Official business',
        'Travel order',
        'Other leave',
    ];

    protected $fillable = ['idemp', 'type', 'start_date', 'end_date', 'half', 'notes', 'created_by'];


    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'idemp', 'id');
    }
}
