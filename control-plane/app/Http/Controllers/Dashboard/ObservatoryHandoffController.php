<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ObservatoryHandoffController extends Controller
{
    /**
     * Issue a one-time handoff code and redirect into Observatory (already session-authenticated).
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $target = $this->issueUrl($request->user(), $request->query('next'));
        if ($target === null) {
            return redirect()
                ->route('monitoring.index')
                ->with('error', 'Observatory is not configured (set OBSERVATORY_URL).');
        }

        return redirect()->away($target);
    }

    /**
     * One-time Observatory link for a CLI token. The new session keeps that token's abilities.
     */
    public function open(Request $request): JsonResponse
    {
        $target = $this->issueUrl($request->user(), $request->input('next'), $this->tokenAbilities($request->user()));
        if ($target === null) {
            return response()->json(['message' => 'Observatory is not configured.'], 422);
        }

        return response()->json(['url' => $target]);
    }

    /**
     * @param  list<string>|null  $abilities
     */
    private function issueUrl(User $user, mixed $next, ?array $abilities = null): ?string
    {
        $base = rtrim((string) config('stackpilot.observatory_url'), '/');
        if ($base === '') {
            return null;
        }

        $code = Str::random(64);
        $payload = [
            'user_id' => $user->id,
            'issued_at' => now()->timestamp,
        ];
        if ($abilities !== null) {
            $payload['abilities'] = $abilities;
        }
        Cache::put('observatory.handoff.'.$code, $payload, now()->addSeconds(90));

        $path = $this->safeNextPath($next);

        return $base.'/auth/handoff?'.http_build_query(array_filter([
            'code' => $code,
            'next' => $path !== '/' ? $path : null,
        ]));
    }

    /**
     * @return list<string>
     */
    private function tokenAbilities(User $user): array
    {
        if ($user->tokenCan('*') || $user->tokenCan('admin')) {
            return ['*'];
        }

        $abilities = [];
        foreach (['read', 'deploy'] as $ability) {
            if ($user->tokenCan($ability)) {
                $abilities[] = $ability;
            }
        }

        return $abilities === [] ? ['read'] : $abilities;
    }

    private function safeNextPath(mixed $raw): string
    {
        if (! is_string($raw) || $raw === '') {
            return '/';
        }
        // Relative path only — block open redirects.
        if (! str_starts_with($raw, '/') || str_starts_with($raw, '//')) {
            return '/';
        }
        if (str_contains($raw, '://') || str_contains($raw, '\\')) {
            return '/';
        }

        return substr($raw, 0, 200);
    }
}
