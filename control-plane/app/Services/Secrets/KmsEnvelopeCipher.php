<?php

namespace App\Services\Secrets;

use Aws\Kms\KmsClient;
use Aws\Kms\Exception\KmsException;
use RuntimeException;

/**
 * Envelope encryption: AWS KMS generates a per-row data key; plaintext is encrypted with
 * libsodium secretbox using that key. The encrypted DEK is stored next to the ciphertext.
 * Decrypt requires KMS permission + the ciphertext — a DB dump alone is not enough.
 */
final class KmsEnvelopeCipher
{
    private const PAYLOAD_VERSION = 1;

    private static ?KmsClient $client = null;

    public static function isEnabled(): bool
    {
        $id = config('stackpilot.secrets.kms_key_id');

        return is_string($id) && trim($id) !== '';
    }

    public static function encrypt(string $plaintext): string
    {
        if ($plaintext === '') {
            throw new RuntimeException('KMS envelope: refusing to encrypt empty string.');
        }

        $client = self::client();

        try {
            $gen = $client->generateDataKey([
                'KeyId'       => config('stackpilot.secrets.kms_key_id'),
                'KeySpec'     => 'AES_256',
                'GrantTokens' => self::grantTokens(),
            ]);
        } catch (KmsException $e) {
            throw new RuntimeException('KMS GenerateDataKey failed: '.$e->getMessage(), 0, $e);
        }

        $dek = self::binaryBlob($gen['Plaintext'] ?? null);
        $encryptedDek = self::binaryBlob($gen['CiphertextBlob'] ?? null);

        if (strlen($dek) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('KMS returned unexpected data key length.');
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($plaintext, $nonce, $dek);
        sodium_memzero($dek);

        $payload = [
            'v'  => self::PAYLOAD_VERSION,
            'ek' => base64_encode($encryptedDek),
            'n'  => base64_encode($nonce),
            'c'  => base64_encode($cipher),
        ];

        return 'sp3:'.base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public static function decrypt(string $sp3Body): string
    {
        $raw = base64_decode($sp3Body, true);
        if ($raw === false) {
            throw new RuntimeException('sp3: invalid base64 payload.');
        }

        $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (($payload['v'] ?? null) !== self::PAYLOAD_VERSION) {
            throw new RuntimeException('sp3: unsupported payload version.');
        }

        $ek = base64_decode($payload['ek'] ?? '', true);
        $nonce = base64_decode($payload['n'] ?? '', true);
        $cipher = base64_decode($payload['c'] ?? '', true);
        if ($ek === false || $nonce === false || $cipher === false) {
            throw new RuntimeException('sp3: corrupt inner fields.');
        }

        $client = self::client();

        try {
            $dec = $client->decrypt([
                'CiphertextBlob' => $ek,
                'GrantTokens'    => self::grantTokens(),
            ]);
        } catch (KmsException $e) {
            throw new RuntimeException('KMS Decrypt failed: '.$e->getMessage(), 0, $e);
        }

        $dek = self::binaryBlob($dec['Plaintext'] ?? null);
        if (strlen($dek) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('KMS Decrypt returned unexpected key length.');
        }

        $plain = sodium_crypto_secretbox_open($cipher, $nonce, $dek);
        sodium_memzero($dek);

        if ($plain === false) {
            throw new RuntimeException('sp3: sodium open failed (tampered ciphertext).');
        }

        return $plain;
    }

    /**
     * Lightweight health check (DescribeKey — no data-key generation).
     */
    public static function healthCheck(): array
    {
        if (! self::isEnabled()) {
            return ['ok' => true, 'detail' => 'KMS not configured (optional)'];
        }

        try {
            $client = self::client();
            $client->describeKey([
                'KeyId' => config('stackpilot.secrets.kms_key_id'),
            ]);

            return ['ok' => true, 'detail' => 'KMS key reachable'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    private static function client(): KmsClient
    {
        if (self::$client instanceof KmsClient) {
            return self::$client;
        }

        $region = config('stackpilot.secrets.kms_region');
        if (! is_string($region) || $region === '') {
            $region = 'us-east-1';
        }

        self::$client = new KmsClient([
            'version' => 'latest',
            'region'  => $region,
        ]);

        return self::$client;
    }

    /**
     * @return list<string>
     */
    private static function grantTokens(): array
    {
        $raw = config('stackpilot.secrets.kms_grant_tokens');
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    private static function binaryBlob(mixed $v): string
    {
        if ($v === null) {
            return '';
        }
        if (is_string($v)) {
            return $v;
        }
        if ($v instanceof \Psr\Http\Message\StreamInterface) {
            $v->rewind();

            return $v->getContents();
        }

        return '';
    }
}
