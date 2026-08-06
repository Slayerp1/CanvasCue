<?php

namespace App\Support;

class Avatar
{
    public static function initials(string $name): string
    {
        $words = explode(' ', trim($name));
        $initials = '';

        foreach ($words as $word) {
            $initials .= strtoupper(substr($word, 0, 1));
        }

        return substr($initials, 0, 2) ?: '??';
    }
}
