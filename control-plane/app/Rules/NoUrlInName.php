<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NoUrlInName implements ValidationRule
{
    public static function containsUrl(string $value): bool
    {
        $match = preg_match(
            '~(?:\b[a-z][a-z0-9+.-]{1,15}\s*://|\b(?:https?|ftp|mailto|ssh|file|data)\s*:|\bwww\s*\.)|(?<![\p{L}\p{N}_-])(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+[\p{L}]{2,}(?![\p{L}\p{N}-])~iu',
            $value
        );

        return $match !== 0;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::containsUrl($value)) {
            $fail('The :attribute field must not contain a URL or domain name.');
        }
    }
}
