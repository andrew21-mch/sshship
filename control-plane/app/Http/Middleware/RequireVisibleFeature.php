<?php

namespace App\Http\Middleware;

use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** 404s routes of features hidden through SSHSHIP_HIDDEN_FEATURES. */
class RequireVisibleFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_if(Features::hidden($feature), 404);

        return $next($request);
    }
}
