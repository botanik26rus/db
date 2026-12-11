<?php

namespace App\Support;

final class PhoneNumber
{
    /** Normalize international numbers without guessing the country. */
    public static function normalize(string $value): ?string
    {
        $value = preg_replace('/[\s()\-]+/u', '', trim($value));

        if ($value === null || ! preg_match('/^\+[1-9][0-9]{1,14}$/D', $value)) {
            return null;
        }

        return $value;
    }
}
