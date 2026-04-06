<?php

namespace App\Support;

use App\Services\Settings\SettingsStore;

class VpsReseller
{
    public static function enabled(): bool
    {
        /** @var SettingsStore $settings */
        $settings = app(SettingsStore::class);

        $raw = $settings->getString('vps_reseller.enabled', null);
        if (is_string($raw)) {
            return $settings->getBool('vps_reseller.enabled', (bool) config('vps_reseller.enabled'));
        }

        return (bool) config('vps_reseller.enabled');
    }
}

