<?php

namespace App\Http\Middleware;

use App\Models\OpenclawToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OpenclawTokenAuth
{
    /**
     * Authenticate OpenClaw using Bearer token.
     *
     * Sets request attributes:
     * - openclaw_token: OpenclawToken
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) ($request->bearerToken() ?? '');
        if ($token === '') {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $hash = hash('sha256', $token);
        $row = OpenclawToken::query()->where('token_hash', $hash)->first();
        if (! $row) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $row->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('openclaw_token', $row);

        return $next($request);
    }
}

