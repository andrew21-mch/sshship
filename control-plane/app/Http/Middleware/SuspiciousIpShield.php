<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Temporary IP ban after repeated client errors or aggressive 404 scanning.
 * Runs early; records strikes after the response is produced.
 */
class SuspiciousIpShield
{
    private const CACHE_BAN = 'stackpilot:ip-ban:';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('stackpilot.security.ip_shield_enabled', true)) {
            return $next($request);
        }

        if ($this->shouldExclude($request)) {
            return $next($request);
        }

        $ip = (string) $request->ip();

        // Signed-in users are never blocked (avoids locking out workspace owners).
        // Token clients (ship CLI, Observatory) aren't resolved by the session guard here, and mobile
        // carriers put thousands of users behind one CGNAT IP, so API tokens are left to Sanctum +
        // per-user rate limits instead of IP bans.
        if ($request->user() || $request->bearerToken()) {
            return $next($request);
        }

        if ($this->isBanned($ip)) {
            return $this->denied($request);
        }

        $response = $next($request);

        if (! config('stackpilot.security.ip_shield_enabled', true)) {
            return $response;
        }

        $this->recordAfterResponse($request, $response, $ip);

        return $response;
    }

    private function shouldExclude(Request $request): bool
    {
        foreach (config('stackpilot.security.excluded_patterns', []) as $pattern) {
            if ($pattern !== '' && $request->is($pattern)) {
                return true;
            }
        }

        return false;
    }

    private function isBanned(string $ip): bool
    {
        try {
            return Cache::has(self::CACHE_BAN.$ip);
        } catch (Throwable $e) {
            // Fail open: a cache outage must not 500 every API/web request (incl. Observatory login).
            Log::warning('SuspiciousIpShield ban check failed: '.$e->getMessage());

            return false;
        }
    }

    private function denied(Request $request): Response
    {
        $msg = 'Access temporarily restricted. Try again later.';
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $msg], 403);
        }

        return response($msg, 403)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function recordAfterResponse(Request $request, Response $response, string $ip): void
    {
        try {
            if ($this->isBanned($ip)) {
                return;
            }

            $status = $response->getStatusCode();

            if ($status === 404) {
                $this->bumpNotFoundFlood($ip);

                return;
            }

            // Avoid counting 422 (validation) — too noisy on legitimate sign-up / forms.
            if (in_array($status, [401, 403, 429], true)) {
                $this->bumpStrike($ip);
            }
        } catch (Throwable $e) {
            Log::warning('SuspiciousIpShield strike recording failed: '.$e->getMessage());
        }
    }

    private function bumpStrike(string $ip): void
    {
        $window = max(60, (int) config('stackpilot.security.strike_window_seconds', 300));
        $max = max(5, (int) config('stackpilot.security.strike_max', 25));
        $banMinutes = max(1, (int) config('stackpilot.security.ban_minutes', 30));

        $key = 'stackpilot:ip-strikes:'.$ip;
        RateLimiter::hit($key, $window);

        if (RateLimiter::tooManyAttempts($key, $max)) {
            RateLimiter::clear($key);
            Cache::put(self::CACHE_BAN.$ip, true, now()->addMinutes($banMinutes));
        }
    }

    private function bumpNotFoundFlood(string $ip): void
    {
        $perMinute = max(10, (int) config('stackpilot.security.not_found_per_minute_max', 80));
        $banMinutes = max(5, (int) config('stackpilot.security.not_found_ban_minutes', 60));

        $key = 'stackpilot:ip-404:'.$ip;
        RateLimiter::hit($key, 60);

        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            RateLimiter::clear($key);
            Cache::put(self::CACHE_BAN.$ip, true, now()->addMinutes($banMinutes));
        }
    }
}
