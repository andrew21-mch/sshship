<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * One or more hostnames separated by spaces ("example.com www.example.com"); bare IPv4 allowed.
 * The value ends up in nginx config and shell commands on the customer's server, so anything that is
 * not a plain hostname is rejected (the executor enforces the same rule again).
 */
class DomainNames implements ValidationRule
{
    private const HOST = '/^(\*\.)?([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/';

    public function __construct(private readonly int $max = 10) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        $names = self::split((string) $value);
        if ($names === [] || count($names) > $this->max) {
            $fail(__('Enter between 1 and :max domain names.', ['max' => $this->max]));

            return;
        }
        foreach ($names as $n) {
            if (filter_var($n, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                continue;
            }
            if (strlen($n) > 253 || ! preg_match(self::HOST, $n)) {
                $fail(__(':name is not a valid domain name (for example app.example.com).', ['name' => $n]));

                return;
            }
        }
    }

    /** @return list<string> */
    public static function split(string $value): array
    {
        return array_values(array_filter(preg_split('/\s+/', strtolower(trim($value))) ?: []));
    }

    /** Strip pasted scheme/path ("https://App.example.com/" → "app.example.com"). */
    public static function normalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $out = [];
        foreach (preg_split('/[\s,]+/', trim($value)) ?: [] as $part) {
            $part = preg_replace('#^[a-z]+://#i', '', $part) ?? $part;
            $part = rtrim(explode('/', $part, 2)[0], '.');
            if ($part !== '') {
                $out[] = strtolower($part);
            }
        }

        return implode(' ', array_unique($out));
    }
}
