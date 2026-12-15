<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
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
}
