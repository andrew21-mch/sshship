<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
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
        $base = rtrim((string) config('stackpilot.observatory_url'), '/');
        if ($base === '') {
            return redirect()
                ->route('monitoring.index')
                ->with('error', 'Observatory is not configured (set OBSERVATORY_URL).');
        }

        $code = Str::random(64);
        Cache::put('observatory.handoff.'.$code, [
            'user_id' => $request->user()->id,
            'issued_at' => now()->timestamp,
        ], now()->addSeconds(90));

        $next = $this->safeNextPath($request->query('next'));

        $target = $base.'/auth/handoff?'.http_build_query(array_filter([
            'code' => $code,
            'next' => $next !== '/' ? $next : null,
        ]));

        return redirect()->away($target);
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
