<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class WebhookUrl implements ValidationRule
{
    public function __construct(
        private readonly string $provider,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || ! self::isAllowed($value, $this->provider)) {
            $fail(match ($this->provider) {
                'slack' => 'Use a valid Slack webhook URL from hooks.slack.com.',
                'discord' => 'Use a valid Discord webhook URL from discord.com.',
                'generic' => 'Use a public HTTPS webhook URL.',
                default => 'Invalid webhook URL.',
            });
        }
    }

    public static function isAllowed(string $value, string $provider): bool
    {
        $parts = parse_url(trim($value));
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        $port = isset($parts['port']) ? (int) $parts['port'] : null;

        if ($scheme !== 'https') {
            return false;
        }

        if ($port !== null && $port !== 443) {
            return false;
        }

        return match ($provider) {
            'slack' => $host === 'hooks.slack.com' && str_starts_with($path, '/services/'),
            'discord' => in_array($host, [
                'discord.com',
                'canary.discord.com',
                'ptb.discord.com',
                'discordapp.com',
            ], true) && str_starts_with($path, '/api/webhooks/'),
            // Generic HTTPS callbacks for ops tooling (PagerDuty-adjacent sinks, Zapier, custom).
            'generic' => self::isSafePublicHttpsHost($host),
            default => false,
        };
    }

    private static function isSafePublicHttpsHost(string $host): bool
    {
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        // Block obvious metadata / link-local names.
        if (in_array($host, ['metadata.google.internal', 'metadata'], true)) {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $host);
    }
}
