<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    use HasFactory;

    protected $primaryKey = 'idattend';

    protected $fillable = ['date', 'amin', 'amout', 'pmin', 'pmout', 'preab', 'idemp'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }
}
