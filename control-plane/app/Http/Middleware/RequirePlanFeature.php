<?php

namespace App\Http\Middleware;

use App\Services\PlanLimits;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage in routes:
 *   ->middleware('plan:ssh_terminal')
 *   ->middleware('plan:teams')
 *
 * For JSON (API) requests returns 403 JSON.
 * For web requests redirects back with a plan_error flash.
 */
class RequirePlanFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();

        if (! $user || PlanLimits::for($user)->cannot($feature)) {
            $limits  = $user ? PlanLimits::for($user) : null;
            $message = $limits
                ? $limits->upgradeMessage($feature)
                : 'This feature requires a paid plan.';

            if ($request->expectsJson()) {
                return response()->json(['error' => $message, 'upgrade_required' => true], 403);
            }

            return redirect()->back()->with('plan_error', $message);
        }

        return $next($request);
    }
}
