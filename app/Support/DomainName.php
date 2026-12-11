<?php

namespace App\Support;

final class DomainName
{
    public static function normalize(string $name): ?string
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        // UTS #46 handles Cyrillic and other internationalized domain names.
        $ascii = idn_to_ascii($name, IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_USE_STD3_RULES, INTL_IDNA_VARIANT_UTS46);
        if ($ascii === false) {
            return null;
        }
        $ascii = strtolower($ascii);
        if (str_ends_with($ascii, '.')) {
            $ascii = substr($ascii, 0, -1);
        }

        if (strlen($ascii) > 253 || ! str_contains($ascii, '.')) {
            return null;
        }

        $labels = explode('.', $ascii);
        foreach ($labels as $label) {
            if (! preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/D', $label)) {
                return null;
            }
        }

        // Do not accept IPv4 addresses or all-numeric top-level labels.
        if (! preg_match('/[a-z]/', end($labels))) {
            return null;
        }

        return $ascii;
    }

    public static function display(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return $name;
        }

        return idn_to_utf8($name, IDNA_NONTRANSITIONAL_TO_UNICODE, INTL_IDNA_VARIANT_UTS46) ?: $name;
    }
}
