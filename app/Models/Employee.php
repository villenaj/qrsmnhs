<?php

namespace App\Models;

use App\Support\PhotoStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\Notifiable;

class Employee extends Model
{
    use HasFactory, Notifiable;

    // Employee IDs are the 7-digit numbers entered by hand, not auto-increment.
    public $incrementing = false;

    protected $fillable = [
        'id',
        'firstname',
        'middlename',
        'lastname',
        'age',
        'position',
        'birthday',
        'startdate',
        'email',
        'phone',
        'image',
        'schedule_id',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'deactivated_at' => 'datetime',
            'card_version' => 'integer',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'idemp', 'id');
    }

    /** Phone notifications go to the employee's login, if it has any. */
    public function routeNotificationForWebpush()
    {
        return $this->user?->pushSubscriptions ?? collect();
    }

    /** The employee's own schedule, or the office default. */
    public function workSchedule(): Schedule
    {
        return $this->schedule ?? Schedule::officeDefault();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /** URL of the employee's photo, or null. */
    public function getPhotoUrlAttribute(): ?string
    {
        return app(PhotoStore::class)->url($this->image);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->firstname . ' ' . $this->lastname);
    }
}
