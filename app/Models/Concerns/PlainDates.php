<?php

namespace App\Models\Concerns;

use Carbon\Carbon;

/**
 * Stores the attributes in $plainDates as "YYYY-MM-DD" (no time), so date range
 * queries compare correctly on every database, and reads them back as Carbon.
 */
trait PlainDates
{
    public function setAttribute($key, $value)
    {
        if (in_array($key, $this->plainDates, true) && $value !== null && $value !== '') {
            $value = Carbon::parse($value)->toDateString();
        }

        return parent::setAttribute($key, $value);
    }

    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);
        if (in_array($key, $this->plainDates, true) && is_string($value) && $value !== '') {
            return Carbon::parse($value)->startOfDay();
        }

        return $value;
    }
}
