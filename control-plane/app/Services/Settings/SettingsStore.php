<?php

namespace App\Services\Settings;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;

class SettingsStore
{
    private const CACHE_KEY = 'app_settings:all:v1';

    /**
     * @return array<string, string|null>
     */
    private function all(): array
    {
        /** @var array<string, string|null> $all */
        $all = Cache::remember(self::CACHE_KEY, now()->addMinutes(5), function (): array {
            return AppSetting::query()
                ->pluck('value', 'key')
                ->map(fn ($v) => is_string($v) ? $v : null)
                ->toArray();
        });

        return $all;
    }

    public function getString(string $key, ?string $default = null): ?string
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $v = $this->getString($key, null);
        if ($v === null) {
            return $default;
        }

        $vv = strtolower(trim($v));
        if ($vv === '') {
            return $default;
        }

        return ! in_array($vv, ['0', 'false', 'no', 'off', 'n'], true);
    }

    /**
     * @param array<string, string|null> $values
     */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            AppSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value],
            );
        }

        Cache::forget(self::CACHE_KEY);
    }
}

