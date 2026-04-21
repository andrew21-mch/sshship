<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Prevent SSRF + “port scan” style misuse by restricting endpoints to public internet addresses.
 *
 * - Accepts either a URL (http/https) or a hostname/IP + port.
 * - Rejects localhost, private ranges, link-local, multicast, and metadata IPs.
 * - If hostname resolves to any disallowed IP, rejects.
 */
final class PublicEndpoint implements ValidationRule
{
    public function __construct(
        private readonly bool $allowHttpOnly = false,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (! is_string($value)) {
            $fail('Invalid endpoint.');
            return;
        }

        $v = trim($value);

        // URL mode
        if (str_contains($v, '://')) {
            $parts = parse_url($v);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            if (! in_array($scheme, ['http', 'https'], true)) {
                $fail('Only http:// and https:// URLs are allowed.');
                return;
            }
            if ($this->allowHttpOnly && $scheme !== 'https') {
                $fail('Only https:// URLs are allowed.');
                return;
            }
            $host = (string) ($parts['host'] ?? '');
            if ($host === '') {
                $fail('URL host is required.');
                return;
            }
            if (! $this->isPublicHost($host)) {
                $fail('URL host must be a public internet address.');
                return;
            }
            return;
        }

        // Host/IP mode (used for TCP checks)
        if (! $this->isPublicHost($v)) {
            $fail('Host must be a public internet address.');
        }
    }

    private function isPublicHost(string $host): bool
    {
        $h = trim($host, " \t\r\n[]");
        if ($h === '' || strlen($h) > 255) {
            return false;
        }

        $lower = strtolower($h);
        if (in_array($lower, ['localhost', 'localhost.localdomain'], true)) {
            return false;
        }

        // If literal IP, validate directly.
        if (filter_var($h, FILTER_VALIDATE_IP)) {
            return $this->isPublicIp($h);
        }

        // Basic hostname sanity.
        if (! preg_match('/^(?=.{1,255}$)([a-z0-9](?:[a-z0-9\\-]{0,61}[a-z0-9])?)(\\.[a-z0-9](?:[a-z0-9\\-]{0,61}[a-z0-9])?)*$/i', $h)) {
            return false;
        }

        // Resolve DNS and ensure every A/AAAA record is public.
        $ips = [];
        $a = @dns_get_record($h, DNS_A);
        if (is_array($a)) {
            foreach ($a as $r) {
                if (is_array($r) && isset($r['ip']) && is_string($r['ip'])) {
                    $ips[] = $r['ip'];
                }
            }
        }
        $aaaa = @dns_get_record($h, DNS_AAAA);
        if (is_array($aaaa)) {
            foreach ($aaaa as $r) {
                if (is_array($r) && isset($r['ipv6']) && is_string($r['ipv6'])) {
                    $ips[] = $r['ipv6'];
                }
            }
        }

        // If DNS fails, do not allow ambiguous targets.
        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    private function isPublicIp(string $ip): bool
    {
        // Blocks private, reserved, loopback, link-local, multicast, etc.
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        // Explicit metadata IP (not covered consistently in all environments).
        if ($ip === '169.254.169.254') {
            return false;
        }

        return true;
    }
}

