<?php

namespace App\Services\Sso;

use App\Models\TeamSsoConnection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class OidcClient
{
    public function __construct(
        private readonly OidcDiscovery $discovery,
        private readonly OidcIdTokenVerifier $verifier,
    ) {}

    /**
     * @return array{authorization_url: string, state: string, nonce: string, code_verifier: string}
     */
    public function beginAuthorization(TeamSsoConnection $connection, string $redirectUri): array
    {
        $doc = $this->discovery->document($connection->issuer);
        $state = Str::random(48);
        $nonce = Str::random(48);
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $connection->client_id,
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', $connection->oidcScopes()),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);

        return [
            'authorization_url' => $doc['authorization_endpoint'].'?'.$query,
            'state' => $state,
            'nonce' => $nonce,
            'code_verifier' => $codeVerifier,
        ];
    }

    /**
     * @return array{claims: array<string, mixed>, access_token: ?string}
     */
    public function exchangeCode(
        TeamSsoConnection $connection,
        string $code,
        string $redirectUri,
        string $nonce,
        string $codeVerifier,
    ): array {
        $doc = $this->discovery->document($connection->issuer);

        $response = Http::asForm()
            ->timeout(15)
            ->withBasicAuth($connection->client_id, $connection->client_secret)
            ->post($doc['token_endpoint'], [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
                'client_id' => $connection->client_id,
                'code_verifier' => $codeVerifier,
            ]);

        // Some IdPs reject Basic auth and expect client_secret in body.
        if (! $response->successful()) {
            $response = Http::asForm()
                ->timeout(15)
                ->post($doc['token_endpoint'], [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'redirect_uri' => $redirectUri,
                    'client_id' => $connection->client_id,
                    'client_secret' => $connection->client_secret,
                    'code_verifier' => $codeVerifier,
                ]);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Token exchange failed (HTTP '.$response->status().').');
        }

        $body = $response->json();
        if (! is_array($body) || empty($body['id_token']) || ! is_string($body['id_token'])) {
            throw new RuntimeException('Token response missing id_token.');
        }

        $claims = $this->verifier->verify(
            idToken: $body['id_token'],
            issuer: $connection->issuer,
            clientId: $connection->client_id,
            expectedNonce: $nonce,
            jwksUri: $doc['jwks_uri'],
        );

        return [
            'claims' => $claims,
            'access_token' => isset($body['access_token']) && is_string($body['access_token'])
                ? $body['access_token']
                : null,
        ];
    }

    /**
     * Probe discovery + JWKS without completing a login (admin “Test connection”).
     *
     * @return array{issuer: string, authorization_endpoint: string, token_endpoint: string, jwks_keys: int}
     */
    public function probe(TeamSsoConnection $connection): array
    {
        $this->discovery->forget($connection->issuer);
        $doc = $this->discovery->document($connection->issuer);
        $keys = $this->discovery->jwks($doc['jwks_uri']);

        return [
            'issuer' => $doc['issuer'],
            'authorization_endpoint' => $doc['authorization_endpoint'],
            'token_endpoint' => $doc['token_endpoint'],
            'jwks_keys' => count($keys),
        ];
    }
}
