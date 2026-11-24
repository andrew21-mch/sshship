<?php

namespace App\Http\Middleware;

use App\Support\Markets;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the UI language: signed-in user's choice → "locale" cookie → browser Accept-Language →
 * francophone country (edge geo header) → app default.
 */
class SetLocale
{
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = self::resolve($request);
        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }

    /** @return list<string> */
    public static function supported(): array
    {
        return (array) config('stackpilot.locales', ['en', 'fr']);
    }

    public static function resolve(Request $request): string
    {
        $supported = self::supported();
        $pick = static fn (?string $l) => is_string($l) && in_array(strtolower(substr($l, 0, 2)), $supported, true)
            ? strtolower(substr($l, 0, 2))
            : null;

        return $pick($request->user()?->locale)
            ?? $pick($request->cookie(self::COOKIE))
            // getPreferredLanguage() falls back to the first supported locale when the header is absent,
            // which would hide the country check below — only use it when the browser sent one.
            ?? (trim((string) $request->header('Accept-Language')) !== '' ? $pick($request->getPreferredLanguage($supported)) : null)
            ?? (($c = Markets::guessCountry($request)) && Markets::isFrancophone($c) && in_array('fr', $supported, true) ? 'fr' : null)
            ?? (string) config('app.locale', 'en');
    }
}
