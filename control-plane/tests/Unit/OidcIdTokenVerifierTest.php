<?php

namespace Tests\Unit;

use App\Services\Sso\OidcDiscovery;
use App\Services\Sso\OidcIdTokenVerifier;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class OidcIdTokenVerifierTest extends TestCase
{
    public function test_verifies_valid_rs256_id_token(): void
    {
        [$privatePem, $jwk] = $this->generateRsaJwk();
        $nonce = 'nonce-abc';
        $issuer = 'https://idp.example.com';
        $clientId = 'my-client';

        $now = time();
        $payload = [
            'iss' => $issuer,
            'aud' => $clientId,
            'sub' => 'user-1',
            'nonce' => $nonce,
            'iat' => $now,
            'exp' => $now + 300,
            'email' => 'a@acme.com',
            'email_verified' => true,
        ];

        $token = $this->signRs256($privatePem, ['alg' => 'RS256', 'kid' => 'k1', 'typ' => 'JWT'], $payload);

        $verifier = new OidcIdTokenVerifier(new OidcDiscovery);
        $claims = $verifier->verify(
            idToken: $token,
            issuer: $issuer,
            clientId: $clientId,
            expectedNonce: $nonce,
            jwks: [$jwk],
        );

        $this->assertSame('user-1', $claims['sub']);
        $this->assertSame('a@acme.com', $claims['email']);
    }

    public function test_rejects_wrong_nonce(): void
    {
        [$privatePem, $jwk] = $this->generateRsaJwk();
        $now = time();
        $token = $this->signRs256($privatePem, ['alg' => 'RS256', 'kid' => 'k1'], [
            'iss' => 'https://idp.example.com',
            'aud' => 'client',
            'sub' => 'u',
            'nonce' => 'good',
            'iat' => $now,
            'exp' => $now + 300,
        ]);

        $verifier = new OidcIdTokenVerifier(new OidcDiscovery);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('nonce');

        $verifier->verify($token, 'https://idp.example.com', 'client', 'bad', jwks: [$jwk]);
    }

    public function test_rejects_expired_token(): void
    {
        [$privatePem, $jwk] = $this->generateRsaJwk();
        $now = time();
        $token = $this->signRs256($privatePem, ['alg' => 'RS256', 'kid' => 'k1'], [
            'iss' => 'https://idp.example.com',
            'aud' => 'client',
            'sub' => 'u',
            'nonce' => 'n',
            'iat' => $now - 4000,
            'exp' => $now - 1000,
        ]);

        $verifier = new OidcIdTokenVerifier(new OidcDiscovery);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('expired');

        $verifier->verify($token, 'https://idp.example.com', 'client', 'n', jwks: [$jwk]);
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function generateRsaJwk(): array
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $privatePem);
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);

        $jwk = [
            'kty' => 'RSA',
            'kid' => 'k1',
            'use' => 'sig',
            'alg' => 'RS256',
            'n' => $this->b64url($details['rsa']['n']),
            'e' => $this->b64url($details['rsa']['e']),
        ];

        return [$privatePem, $jwk];
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  array<string, mixed>  $payload
     */
    private function signRs256(string $privatePem, array $header, array $payload): string
    {
        $h = $this->b64url(json_encode($header, JSON_THROW_ON_ERROR));
        $p = $this->b64url(json_encode($payload, JSON_THROW_ON_ERROR));
        $signed = $h.'.'.$p;
        $signature = '';
        $ok = openssl_sign($signed, $signature, $privatePem, OPENSSL_ALGO_SHA256);
        $this->assertTrue($ok);

        return $signed.'.'.$this->b64url($signature);
    }

    private function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
