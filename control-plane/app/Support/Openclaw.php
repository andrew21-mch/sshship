<?php

namespace App\Support;

use App\Services\Settings\SettingsStore;

class Openclaw
{
    public static function enabled(): bool
    {
        /** @var SettingsStore $settings */
        $settings = app(SettingsStore::class);

        $raw = $settings->getString('openclaw.enabled', null);
        if (is_string($raw)) {
            return $settings->getBool('openclaw.enabled', (bool) config('openclaw.enabled'));
        }

        return (bool) config('openclaw.enabled');
    }
}

