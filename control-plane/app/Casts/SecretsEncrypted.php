<?php

namespace App\Casts;

use App\Services\Secrets\KmsEnvelopeCipher;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Secret storage priority for **new** writes:
 * 1) AWS KMS envelope (sp3:) when STACKPILOT_SECRETS_KMS_KEY_ID is set
 * 2) Libsodium + STACKPILOT_SECRETS_KEY (sp2:)
 * 3) Laravel Crypt (APP_KEY)
 *
 * Reads support all legacy formats for migration.
 */
final class SecretsEncrypted implements CastsAttributes
{
    private const PREFIX_SP2 = 'sp2:';

    private const PREFIX_SP3 = 'sp3:';

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value)) {
            return null;
        }

        if (str_starts_with($value, self::PREFIX_SP3)) {
            return KmsEnvelopeCipher::decrypt(substr($value, strlen(self::PREFIX_SP3)));
        }

        if (str_starts_with($value, self::PREFIX_SP2)) {
            return self::decryptSodium(substr($value, strlen(self::PREFIX_SP2)));
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            throw new RuntimeException(
                'Cannot decrypt attribute ['.$key.'] on ['.$model::class.']: '.$e->getMessage(),
                0,
                $e
            );
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $plain = is_string($value) ? $value : (string) $value;

        if (KmsEnvelopeCipher::isEnabled()) {
            return self::PREFIX_SP3.KmsEnvelopeCipher::encrypt($plain);
        }

        $master = self::secretsKeyBinary();
        if ($master !== null) {
            return self::PREFIX_SP2.self::encryptSodium($plain, $master);
        }

        return Crypt::encryptString($plain);
    }

    private static function secretsKeyBinary(): ?string
    {
        $b64 = config('stackpilot.secrets.key');
        if (! is_string($b64) || $b64 === '') {
            return null;
        }

        $raw = base64_decode($b64, true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException(
                'stackpilot.secrets.key (STACKPILOT_SECRETS_KEY) must be base64-encoded exactly '.
                SODIUM_CRYPTO_SECRETBOX_KEYBYTES.' bytes. Generate with: php artisan stackpilot:generate-secrets-key'
            );
        }

        return $raw;
    }

    private static function encryptSodium(string $plaintext, string $key): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($plaintext, $nonce, $key);

        return base64_encode($nonce.$cipher);
    }

    private static function decryptSodium(string $b64payload): string
    {
        $key = self::secretsKeyBinary();
        if ($key === null) {
            throw new RuntimeException(
                'STACKPILOT_SECRETS_KEY must be set to decrypt sp2: secrets. Restore the key or run migrations from backup.'
            );
        }

        $raw = base64_decode($b64payload, true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new RuntimeException('Invalid sp2 encrypted payload (corrupt or truncated).');
        }

        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open($cipher, $nonce, $key);
        if ($plain === false) {
            throw new RuntimeException('sp2 decryption failed (wrong STACKPILOT_SECRETS_KEY or corrupt data).');
        }

        return $plain;
    }
}
