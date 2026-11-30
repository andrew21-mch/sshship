<?php

namespace App\Support;

/** Product-level feature visibility (see config stackpilot.hidden_features). */
final class Features
{
    public static function hidden(string $feature): bool
    {
        return in_array($feature, (array) config('stackpilot.hidden_features', []), true);
    }

    public static function visible(string $feature): bool
    {
        return ! self::hidden($feature);
    }
}
