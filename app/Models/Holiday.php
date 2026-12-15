<?php

namespace App\Models;

use App\Models\Concerns\PlainDates;
use Illuminate\Database\Eloquent\Model;

/** A holiday or suspension: nobody is absent on it. half = null (whole day), 'am' or 'pm'. */
class Holiday extends Model
{
    use PlainDates;

    protected array $plainDates = ['date'];

    protected $fillable = ['date', 'name', 'half'];
}
