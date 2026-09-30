<?php

namespace App\Http\Middleware;

use App\Services\Sso\TeamSsoService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When a Business workspace enables enforce_2fa, members with an allowlisted
 * email cannot use the app until they enable authenticator 2FA.
 */
class EnforceWorkspaceTwoFactor
{
    public function __construct(
        private readonly TeamSsoService $sso,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if ($request->routeIs(
            'two-factor.*',
            'logout',
            'verification.*',
            'password.*',
        )) {
            return $next($request);
        }

        $connection = $this->sso->enforcedTwoFactorRequired($user);
        if (! $connection) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Two-factor authentication is required by your workspace SSO policy.',
                'upgrade_required' => false,
            ], 403);
        }

        return redirect()
            ->route('two-factor.show')
            ->with('status', 'This workspace requires two-factor authentication. Enable it to continue.');
    }
}
