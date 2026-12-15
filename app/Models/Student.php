<?php

namespace App\Models;

use App\Support\PhotoStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A learner. Parents and guardians are the users whose email is the learner's guardian_email. */
class Student extends Model
{
    protected $fillable = [
        'lrn', 'firstname', 'middlename', 'lastname', 'sex', 'grade_level', 'section',
        'adviser_idemp', 'email', 'guardian_name', 'guardian_email', 'guardian_phone',
    ];

    protected function casts(): array
    {
        return [
            'grade_level' => 'integer',
            'card_version' => 'integer',
            'active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    // Emails are compared to logins, so keep them in one case.
    public function setEmailAttribute($value): void
    {
        $this->attributes['email'] = $value ? strtolower(trim($value)) : null;
    }

    public function setGuardianEmailAttribute($value): void
    {
        $this->attributes['guardian_email'] = $value ? strtolower(trim($value)) : null;
    }

    public function adviser(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'adviser_idemp', 'id');
    }

    public function scans(): HasMany
    {
        return $this->hasMany(StudentScan::class);
    }

    /** The learner's own login, if they set one up. */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** Parents and guardians with a login (their email is this learner's guardian email). */
    public function guardians()
    {
        if (!$this->guardian_email) {
            return User::query()->whereRaw('1 = 0');
        }

        return User::where('email', $this->guardian_email)->whereNull('disabled_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /** Learners in sections this employee advises. */
    public function scopeAdvisedBy(Builder $query, ?Employee $employee): Builder
    {
        return $query->where('adviser_idemp', $employee?->id ?? 0);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->firstname . ' ' . $this->lastname);
    }

    /** "Dela Cruz, Juan M." as on school forms. */
    public function getFormalNameAttribute(): string
    {
        $middle = $this->middlename ? ' ' . mb_substr($this->middlename, 0, 1) . '.' : '';

        return $this->lastname . ', ' . $this->firstname . $middle;
    }

    /** "Grade 8 · Rizal" */
    public function getClassLabelAttribute(): string
    {
        return 'Grade ' . $this->grade_level . ' · ' . $this->section;
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return app(PhotoStore::class)->url($this->image);
    }
}
