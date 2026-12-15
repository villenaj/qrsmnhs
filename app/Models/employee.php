<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Support\PhotoStore;
use Illuminate\Database\Eloquent\Model;

class employee extends Model
{
    use HasFactory;

    // Employee IDs are the 7-digit numbers entered by hand, not auto-increment.
    public $incrementing = false;
    protected $fillable  = [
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
        'image'
    ];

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
