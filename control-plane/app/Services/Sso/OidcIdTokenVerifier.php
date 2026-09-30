<?php

namespace App\Services\Sso;

use RuntimeException;

/**
 * Validates OIDC ID tokens (RS256 / ES256) using JWKS — no third-party JWT package.
 */
final class OidcIdTokenVerifier
{
    public function __construct(
        private readonly OidcDiscovery $discovery,
    ) {}

    /**
     * @param  list<array<string, mixed>>|null  $jwks
     * @return array<string, mixed> claims
     */
    public function verify(
        string $idToken,
        string $issuer,
        string $clientId,
        string $expectedNonce,
        ?string $jwksUri = null,
        ?array $jwks = null,
    ): array {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new RuntimeException('Malformed ID token.');
        }

        [$h64, $p64, $s64] = $parts;
        $header = $this->jsonDecode($this->b64urlDecode($h64));
        $payload = $this->jsonDecode($this->b64urlDecode($p64));
        $signature = $this->b64urlDecode($s64);

        $alg = (string) ($header['alg'] ?? '');
        $kid = isset($header['kid']) ? (string) $header['kid'] : null;

        if (! in_array($alg, ['RS256', 'ES256'], true)) {
            throw new RuntimeException('Unsupported ID token algorithm: '.$alg);
        }

        if ($jwks === null) {
            if ($jwksUri === null || $jwksUri === '') {
                throw new RuntimeException('JWKS URI required to verify ID token.');
            }
            $jwks = $this->discovery->jwks($jwksUri);
        }

        $jwk = $this->selectKey($jwks, $kid, $alg);
        $signed = $h64.'.'.$p64;

        if ($alg === 'RS256') {
            $this->verifyRs256($signed, $signature, $jwk);
        } else {
            $this->verifyEs256($signed, $signature, $jwk);
        }

        $iss = rtrim((string) ($payload['iss'] ?? ''), '/');
        if ($iss !== rtrim($issuer, '/')) {
            throw new RuntimeException('ID token issuer mismatch.');
        }

        $aud = $payload['aud'] ?? null;
        $audOk = false;
        if (is_string($aud)) {
            $audOk = hash_equals($aud, $clientId);
        } elseif (is_array($aud)) {
            foreach ($aud as $a) {
                if (is_string($a) && hash_equals($a, $clientId)) {
                    $audOk = true;
                    break;
                }
            }
        }
        if (! $audOk) {
            throw new RuntimeException('ID token audience mismatch.');
        }

        $exp = (int) ($payload['exp'] ?? 0);
        $now = time();
        $skew = 120;
        if ($exp < ($now - $skew)) {
            throw new RuntimeException('ID token has expired.');
        }

        $iat = (int) ($payload['iat'] ?? 0);
        if ($iat > ($now + $skew)) {
            throw new RuntimeException('ID token issued in the future.');
        }

        $nonce = (string) ($payload['nonce'] ?? '');
        if ($nonce === '' || ! hash_equals($expectedNonce, $nonce)) {
            throw new RuntimeException('ID token nonce mismatch.');
        }

        if (empty($payload['sub']) || ! is_string($payload['sub'])) {
            throw new RuntimeException('ID token missing subject.');
        }

        return $payload;
    }

    /**
     * @param  list<array<string, mixed>>  $jwks
     * @return array<string, mixed>
     */
    private function selectKey(array $jwks, ?string $kid, string $alg): array
    {
        $candidates = [];
        foreach ($jwks as $key) {
            if (! is_array($key)) {
                continue;
            }
            $kty = (string) ($key['kty'] ?? '');
            $keyAlg = isset($key['alg']) ? (string) $key['alg'] : null;
            $use = isset($key['use']) ? (string) $key['use'] : null;

            if ($use !== null && $use !== 'sig') {
                continue;
            }
            if ($keyAlg !== null && $keyAlg !== $alg) {
                continue;
            }
            if ($alg === 'RS256' && $kty !== 'RSA') {
                continue;
            }
            if ($alg === 'ES256' && $kty !== 'EC') {
                continue;
            }
            if ($kid !== null && isset($key['kid']) && (string) $key['kid'] !== $kid) {
                continue;
            }
            $candidates[] = $key;
        }

        if ($candidates === [] && $kid !== null) {
            // Retry without kid match (some IdPs rotate without matching kid in header edge cases)
            foreach ($jwks as $key) {
                if (is_array($key) && ($key['kty'] ?? '') === ($alg === 'RS256' ? 'RSA' : 'EC')) {
                    $candidates[] = $key;
                    break;
                }
            }
        }

        if ($candidates === []) {
            throw new RuntimeException('No matching JWKS key for ID token.');
        }

        return $candidates[0];
    }

    /**
     * @param  array<string, mixed>  $jwk
     */
    private function verifyRs256(string $signed, string $signature, array $jwk): void
    {
        $n = $this->b64urlDecode((string) ($jwk['n'] ?? ''));
        $e = $this->b64urlDecode((string) ($jwk['e'] ?? ''));
        if ($n === '' || $e === '') {
            throw new RuntimeException('Invalid RSA JWK.');
        }

        $pem = $this->rsaPublicKeyPem($n, $e);
        $ok = openssl_verify($signed, $signature, $pem, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new RuntimeException('ID token signature verification failed.');
        }
    }

    /**
     * @param  array<string, mixed>  $jwk
     */
    private function verifyEs256(string $signed, string $signature, array $jwk): void
    {
        $crv = (string) ($jwk['crv'] ?? '');
        $x = $this->b64urlDecode((string) ($jwk['x'] ?? ''));
        $y = $this->b64urlDecode((string) ($jwk['y'] ?? ''));
        if ($crv !== 'P-256' || strlen($x) !== 32 || strlen($y) !== 32) {
            throw new RuntimeException('Invalid EC P-256 JWK.');
        }

        // JOSE ECDSA signature is R||S (64 bytes); OpenSSL wants DER.
        if (strlen($signature) !== 64) {
            throw new RuntimeException('Invalid ES256 signature length.');
        }
        $der = $this->ieeeP1363ToDer($signature);
        $pem = $this->ecPublicKeyPem($x, $y);
        $ok = openssl_verify($signed, $der, $pem, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new RuntimeException('ID token signature verification failed.');
        }
    }

    private function rsaPublicKeyPem(string $n, string $e): string
    {
        $modulus = $this->asn1Integer($n);
        $exponent = $this->asn1Integer($e);
        $rsaPublicKey = $this->asn1Sequence($modulus.$exponent);
        $bitString = "\x03".$this->asn1Length(strlen($rsaPublicKey) + 1)."\x00".$rsaPublicKey;
        $algId = $this->asn1Sequence(
            $this->asn1Oid('1.2.840.113549.1.1.1'). // rsaEncryption
            "\x05\x00"
        );
        $spki = $this->asn1Sequence($algId.$bitString);

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function ecPublicKeyPem(string $x, string $y): string
    {
        $uncompressed = "\x04".$x.$y;
        $bitString = "\x03".$this->asn1Length(strlen($uncompressed) + 1)."\x00".$uncompressed;
        // ecPublicKey + prime256v1
        $algId = $this->asn1Sequence(
            $this->asn1Oid('1.2.840.10045.2.1').
            $this->asn1Oid('1.2.840.10045.3.1.7')
        );
        $spki = $this->asn1Sequence($algId.$bitString);

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function ieeeP1363ToDer(string $rs): string
    {
        $r = ltrim(substr($rs, 0, 32), "\x00");
        $s = ltrim(substr($rs, 32, 32), "\x00");
        if ($r === '' || (ord($r[0]) & 0x80)) {
            $r = "\x00".$r;
        }
        if ($s === '' || (ord($s[0]) & 0x80)) {
            $s = "\x00".$s;
        }
        $rAsn = "\x02".$this->asn1Length(strlen($r)).$r;
        $sAsn = "\x02".$this->asn1Length(strlen($s)).$s;

        return "\x30".$this->asn1Length(strlen($rAsn.$sAsn)).$rAsn.$sAsn;
    }

    private function asn1Integer(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '' || (ord($bytes[0]) & 0x80)) {
            $bytes = "\x00".$bytes;
        }

        return "\x02".$this->asn1Length(strlen($bytes)).$bytes;
    }

    private function asn1Sequence(string $contents): string
    {
        return "\x30".$this->asn1Length(strlen($contents)).$contents;
    }

    private function asn1Length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $bin = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($bin)).$bin;
    }

    private function asn1Oid(string $oid): string
    {
        $parts = array_map('intval', explode('.', $oid));
        if (count($parts) < 2) {
            throw new RuntimeException('Invalid OID.');
        }
        $first = 40 * $parts[0] + $parts[1];
        $body = chr($first);
        for ($i = 2; $i < count($parts); $i++) {
            $v = $parts[$i];
            if ($v < 0) {
                throw new RuntimeException('Invalid OID component.');
            }
            $stack = [];
            do {
                array_unshift($stack, ($v & 0x7F) | ($stack === [] ? 0x00 : 0x80));
                $v >>= 7;
            } while ($v > 0);
            foreach ($stack as $b) {
                $body .= chr($b);
            }
        }

        return "\x06".$this->asn1Length(strlen($body)).$body;
    }

    private function b64urlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        if ($decoded === false) {
            throw new RuntimeException('Invalid base64url in token.');
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonDecode(string $json): array
    {
        $data = json_decode($json, true);
        if (! is_array($data)) {
            throw new RuntimeException('Invalid JSON in token.');
        }

        return $data;
    }
}
