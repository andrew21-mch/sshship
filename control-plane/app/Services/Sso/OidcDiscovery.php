<?php

namespace App\Services\Sso;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Fetches and caches OIDC discovery documents + JWKS.
 */
final class OidcDiscovery
{
    /**
     * @return array{
     *     issuer: string,
     *     authorization_endpoint: string,
     *     token_endpoint: string,
     *     jwks_uri: string,
     *     end_session_endpoint?: string,
     *     userinfo_endpoint?: string
     * }
     */
    public function document(string $issuer): array
    {
        $issuer = rtrim($issuer, '/');
        $cacheKey = 'oidc.discovery.'.hash('sha256', $issuer);

        /** @var array<string, mixed>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['authorization_endpoint'], $cached['token_endpoint'], $cached['jwks_uri'])) {
            return $cached;
        }

        $url = $issuer.'/.well-known/openid-configuration';
        $response = Http::timeout(12)
            ->acceptJson()
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('OIDC discovery failed (HTTP '.$response->status().'). Check the issuer URL.');
        }

        $doc = $response->json();
        if (! is_array($doc)) {
            throw new RuntimeException('OIDC discovery returned invalid JSON.');
        }

        foreach (['issuer', 'authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $required) {
            if (empty($doc[$required]) || ! is_string($doc[$required])) {
                throw new RuntimeException("OIDC discovery missing required field: {$required}.");
            }
        }

        // Issuer in document should match configured issuer (allow trailing slash variance).
        $docIssuer = rtrim((string) $doc['issuer'], '/');
        if ($docIssuer !== $issuer) {
            throw new RuntimeException('OIDC discovery issuer mismatch. Expected '.$issuer.', got '.$docIssuer.'.');
        }

        $normalized = [
            'issuer' => $docIssuer,
            'authorization_endpoint' => (string) $doc['authorization_endpoint'],
            'token_endpoint' => (string) $doc['token_endpoint'],
            'jwks_uri' => (string) $doc['jwks_uri'],
        ];
        if (! empty($doc['end_session_endpoint']) && is_string($doc['end_session_endpoint'])) {
            $normalized['end_session_endpoint'] = $doc['end_session_endpoint'];
        }
        if (! empty($doc['userinfo_endpoint']) && is_string($doc['userinfo_endpoint'])) {
            $normalized['userinfo_endpoint'] = $doc['userinfo_endpoint'];
        }

        Cache::put($cacheKey, $normalized, now()->addHours(6));

        return $normalized;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function jwks(string $jwksUri): array
    {
        $cacheKey = 'oidc.jwks.'.hash('sha256', $jwksUri);
        /** @var list<array<string, mixed>>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        $response = Http::timeout(12)->acceptJson()->get($jwksUri);
        if (! $response->successful()) {
            throw new RuntimeException('Failed to fetch JWKS (HTTP '.$response->status().').');
        }

        $body = $response->json();
        $keys = is_array($body) && isset($body['keys']) && is_array($body['keys']) ? $body['keys'] : [];
        if ($keys === []) {
            throw new RuntimeException('JWKS contained no keys.');
        }

        /** @var list<array<string, mixed>> $keys */
        Cache::put($cacheKey, $keys, now()->addHours(6));

        return $keys;
    }

    public function forget(string $issuer): void
    {
        $issuer = rtrim($issuer, '/');
        Cache::forget('oidc.discovery.'.hash('sha256', $issuer));
    }
}
