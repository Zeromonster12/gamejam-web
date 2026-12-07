<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class Dates
{
    public static function iso(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return Carbon::parse($value)->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
