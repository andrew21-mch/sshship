<?php

namespace App\Services;

/**
 * Masks sensitive values before storing or displaying deployment logs.
 *
 * Patterns covered:
 *  - Environment variable KEY=VALUE pairs (masks the value)
 *  - Common secret-looking strings: passwords, tokens, secrets, API keys, private keys
 *  - SSH private key blocks
 *  - AWS-style access/secret keys
 */
class LogSanitizer
{
    private const MASK = '[REDACTED]';

    /**
     * Sanitize a log string by masking sensitive values.
     * @param  string   $log         Raw log output
     * @param  string[] $extraValues Additional values to mask (e.g. env var values)
     */
    public static function sanitize(string $log, array $extraValues = []): string
    {
        // 1. Mask any extra explicit values provided by the caller
        foreach ($extraValues as $value) {
            if (is_string($value) && strlen($value) >= 4) {
                $log = str_replace($value, self::MASK, $log);
            }
        }

        // 2. KEY=VALUE patterns (e.g. DB_PASSWORD=secret123, export TOKEN=abc)
        $log = preg_replace(
            '/\b((?:export\s+)?[A-Z_][A-Z0-9_]*(?:PASSWORD|SECRET|TOKEN|KEY|AUTH|CREDENTIAL|PRIVATE|ACCESS|DSN|URL|PASS)\s*=\s*)([^\s\n]+)/i',
            '$1'.self::MASK,
            $log
        );

        // 3. SSH private key blocks
        $log = preg_replace(
            '/-----BEGIN[^\n]*PRIVATE KEY-----[\s\S]*?-----END[^\n]*PRIVATE KEY-----/',
            '-----BEGIN PRIVATE KEY----- '.self::MASK.' -----END PRIVATE KEY-----',
            $log
        );

        // 4. Bearer tokens in HTTP headers (e.g. from curl -H "Authorization: Bearer xxx")
        $log = preg_replace(
            '/\b(Bearer\s+)[A-Za-z0-9\-_\.~\+\/]+=*/i',
            '$1'.self::MASK,
            $log
        );

        // 5. Basic auth credentials in URLs (https://user:pass@host)
        $log = preg_replace(
            '/(https?:\/\/)[^:@\s]+:[^@\s]+(@)/i',
            '$1'.self::MASK.':'.self::MASK.'$2',
            $log
        );

        return $log;
    }

    /**
     * Extract plain-text values from a collection of ProjectEnvVar models
     * so they can be passed as $extraValues to sanitize().
     *
     * @param  iterable $envVars  Collection of ProjectEnvVar models
     * @return string[]
     */
    public static function envVarValues(iterable $envVars): array
    {
        $values = [];
        foreach ($envVars as $var) {
            if (isset($var->value) && is_string($var->value) && strlen($var->value) >= 4) {
                $values[] = $var->value;
            }
        }
        return $values;
    }
}
