<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TeamSsoConnection;
use App\Services\Sso\OidcClient;
use App\Services\Sso\TeamSsoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Observatory SSO entry — returns IdP authorize URL; callback still hits web /sso/callback.
 */
class SsoAuthApiController extends Controller
{
    public function __construct(
        private readonly TeamSsoService $sso,
        private readonly OidcClient $oidc,
    ) {}

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'workspace' => ['nullable', 'string', 'max:255'],
            'next' => ['nullable', 'string', 'max:200'],
        ]);

        $email = isset($data['email']) ? strtolower(trim($data['email'])) : '';
        $workspace = isset($data['workspace']) ? trim($data['workspace']) : '';

        $connection = null;
        if ($workspace !== '') {
            $connection = $this->sso->findEnabledByTeamSlug($workspace);
        }
        if (! $connection && $email !== '') {
            $connection = $this->sso->findEnabledByEmail($email);
        }

        if (! $connection) {
            throw ValidationException::withMessages([
                'email' => ['No SSO workspace matched. Use your work email or workspace slug.'],
            ]);
        }

        $next = $this->safeNext($data['next'] ?? null);

        try {
            $redirectUri = route('sso.callback', absolute: true);
            $auth = $this->oidc->beginAuthorization($connection, $redirectUri);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages([
                'email' => ['Could not start SSO. Check IdP configuration.'],
            ]);
        }

        Cache::put('sso.oidc.'.$auth['state'], [
            'connection_id' => $connection->id,
            'nonce' => $auth['nonce'],
            'code_verifier' => $auth['code_verifier'],
            'ip' => $request->ip(),
            'client' => 'observatory',
            'next' => $next,
        ], now()->addMinutes(10));

        return response()->json([
            'authorization_url' => $auth['authorization_url'],
            'provider' => $connection->provider,
            'team' => $connection->team?->slug,
        ]);
    }

    private function safeNext(mixed $raw): string
    {
        if (! is_string($raw) || $raw === '') {
            return '/';
        }
        if (! str_starts_with($raw, '/') || str_starts_with($raw, '//')) {
            return '/';
        }
        if (str_contains($raw, '://') || str_contains($raw, '\\')) {
            return '/';
        }

        return substr($raw, 0, 200);
    }
}
