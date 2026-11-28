<?php

namespace App\Services\WebPush;

use RuntimeException;

/**
 * Minimal P-256 helpers on top of ext-openssl (no extra composer packages).
 */
final class Ec
{
    // SubjectPublicKeyInfo prefix for an uncompressed prime256v1 point.
    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /**
     * @return array{public: string, private_pem: string, key: \OpenSSLAsymmetricKey}
     */
    public static function generate(): array
    {
        $key = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);
        if ($key === false) {
            throw new RuntimeException('Could not generate a P-256 key: '.(openssl_error_string() ?: 'unknown error'));
        }

        $details = openssl_pkey_get_details($key);
        if (! \is_array($details) || ! isset($details['ec']['x'], $details['ec']['y'])) {
            throw new RuntimeException('Could not read the generated P-256 key.');
        }

        $pem = '';
        openssl_pkey_export($key, $pem);

        return [
            'public' => "\x04".self::pad32($details['ec']['x']).self::pad32($details['ec']['y']),
            'private_pem' => $pem,
            'key' => $key,
        ];
    }

    /** OpenSSL public key from a raw 65-byte uncompressed point. */
    public static function publicKeyFromRaw(string $point): \OpenSSLAsymmetricKey
    {
        if (\strlen($point) !== 65 || $point[0] !== "\x04") {
            throw new RuntimeException('Invalid P-256 public key.');
        }

        $der = hex2bin(self::SPKI_PREFIX).$point;
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new RuntimeException('Invalid P-256 public key.');
        }

        return $key;
    }

    /** SEC1 "EC PRIVATE KEY" PEM from raw d (32 bytes) + public point (65 bytes). */
    public static function privateKeyPem(string $d, string $public): string
    {
        $der = hex2bin('30770201010420').$d
            .hex2bin('a00a06082a8648ce3d030107')
            .hex2bin('a144034200').$public;

        return "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n";
    }

    public static function sharedSecret(\OpenSSLAsymmetricKey $private, \OpenSSLAsymmetricKey $peerPublic): string
    {
        $secret = openssl_pkey_derive($peerPublic, $private);
        if ($secret === false) {
            throw new RuntimeException('ECDH failed: '.(openssl_error_string() ?: 'unknown error'));
        }

        return self::pad32($secret);
    }

    private static function pad32(string $bin): string
    {
        return str_pad($bin, 32, "\0", STR_PAD_LEFT);
    }
}
