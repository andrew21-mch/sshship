<?php

use App\Support\UserFacingException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\SuspiciousIpShield::class);
        $middleware->prepend(\App\Http\Middleware\TrustProxies::class);
        $middleware->statefulApi();
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->web(append: [\App\Http\Middleware\SetLocale::class]);
        // Locale cookie holds only "en"/"fr"; keep it readable without decryption.
        $middleware->encryptCookies(except: ['locale']);
        // Payment providers can't send CSRF tokens; each webhook verifies itself (signature / API re-fetch).
        $middleware->validateCsrfTokens(except: ['stripe/*', 'webhooks/*', 'notifications/push/resubscribe']);
        $middleware->alias([
            'plan'  => \App\Http\Middleware\RequirePlanFeature::class,
            'feature' => \App\Http\Middleware\RequireVisibleFeature::class,
            'admin' => \App\Http\Middleware\RequireAdmin::class,
            'openclaw' => \App\Http\Middleware\OpenclawTokenAuth::class,
            // Sanctum token abilities (API access control)
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (\Throwable $e): void {
            if (app()->runningInConsole()) {
                return;
            }

            if ($e instanceof \Illuminate\Http\Exceptions\HttpResponseException) {
                return;
            }

            // Client errors (validation, etc.) are not "unhandled 500s" — skip noisy report.
            if ($e instanceof ValidationException || $e instanceof AuthenticationException) {
                return;
            }

            $statusCode = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
            if ($statusCode < 500) {
                return;
            }

            $request = app()->bound(Request::class) ? app(Request::class) : null;
            if (! $request instanceof Request) {
                $request = null;
            }

            $reference = (string) str()->uuid();
            if ($request instanceof Request) {
                $request->attributes->set('error_reference', $reference);
            }

            $context = [
                'error_reference' => $reference,
                'exception_class' => $e::class,
                'message' => $e->getMessage(),
                'status_code' => $statusCode,
                'method' => $request?->method(),
                'ip' => $request?->ip(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ];

            try {
                Log::channel('single')->error('Unhandled application exception', $context);
            } catch (\Throwable) {
                try {
                    @file_put_contents(
                        storage_path('logs/http-500-fallback.log'),
                        '['.now()->toDateTimeString().'] ref='.$reference.' '.$e::class.' '.$e->getMessage().PHP_EOL,
                        FILE_APPEND
                    );
                } catch (\Throwable) {
                    // Swallow fallback logging failures to avoid masking the original exception.
                }
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => $e->getMessage() ?: 'Unauthenticated.',
                ], 401);
            }

            return null;
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => $e->getMessage() ?: 'Forbidden.',
                ], 403);
            }

            return null;
        });

        $exceptions->render(function (\Throwable $e, Request $request) {
            // Rate limiters (and similar) throw HttpResponseException with a ready response
            // (e.g. JSON 429). Must not be rewritten as a generic 500.
            if ($e instanceof \Illuminate\Http\Exceptions\HttpResponseException) {
                return $e->getResponse();
            }

            // ValidationException is NOT an HttpException — without this, API clients
            // (Observatory login with bad password / 2FA) get a fake 500 + orphan error_reference.
            if ($e instanceof ValidationException) {
                return null;
            }

            $statusCode = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
            $wantsJson = $request->expectsJson() || $request->is('api/*');

            if ($wantsJson) {
                if ($statusCode < 500) {
                    return null;
                }

                $reference = (string) ($request->attributes->get('error_reference') ?: str()->uuid());
                $message = $request->user() || config('app.debug')
                    ? UserFacingException::message($e)
                    : 'Something went wrong.';

                return response()->json([
                    'message' => $message,
                    'error_reference' => $reference,
                    'exception' => config('app.debug') || $request->user()?->isAdmin() ? $e::class : null,
                ], $statusCode);
            }

            if ($statusCode >= 500 && ($request->routeIs('status.*') || $request->is('status/*'))) {
                $reference = (string) ($request->attributes->get('error_reference') ?: str()->uuid());

                return response()->view('errors.500', [
                    'code' => '500',
                    'title' => 'Status page unavailable',
                    'message' => 'This status page could not be loaded right now. Please try again shortly.',
                    'exception' => $e,
                ], 500);
            }

            if ($statusCode < 500 || ! $request->user()) {
                return null;
            }

            if ($request->is('api/*')) {
                return null;
            }

            $reference = (string) ($request->attributes->get('error_reference') ?: str()->uuid());
            $message = UserFacingException::message($e);

            $redirect = redirect(
                $request->isMethod('GET')
                    ? route('dashboard')
                    : (url()->previous() ?: route('dashboard'))
            );

            return $redirect
                ->with('error', $message)
                ->with('error_reference', $reference);
        });
    })
    ->booted(function (): void {
        // 5 login attempts per minute per email + IP pair
        RateLimiter::for('login', fn (Request $r) =>
            Limit::perMinute(5)->by(strtolower(trim((string) $r->input('email', ''))).'|'.$r->ip())->response(function (Request $request, array $headers) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'message' => 'Too many login attempts. Please wait a minute.',
                    ], 429, $headers);
                }

                return redirect()->back()
                    ->withErrors(['email' => 'Too many login attempts. Please wait a minute.']);
            })
        );

        // Shared limits also cap email-triggering registrations across changing IPs.
        RateLimiter::for('register', fn (Request $r) => [
            Limit::perMinute(5)->by('registration:ip:'.$r->ip()),
            Limit::perMinute(3)->by('registration:email:'.hash('sha256', strtolower(trim((string) $r->input('email', ''))))),
            Limit::perMinute(20)->by('registration:global:minute'),
            Limit::perHour(100)->by('registration:global:hour'),
        ]);

        RateLimiter::for('verification-resend', fn (Request $r) => [
            Limit::perHour(3)->by('verification:user:'.$r->user()->getAuthIdentifier()),
            Limit::perHour(10)->by('verification:ip:'.$r->ip()),
            Limit::perHour(30)->by('verification:global:hour'),
        ]);

        // 60 API requests per minute per user (or IP for unauthenticated)
        RateLimiter::for('api', fn (Request $r) =>
            $r->user()
                ? Limit::perMinute(60)->by($r->user()->id)
                : Limit::perMinute(20)->by($r->ip())
        );

        // GitHub webhooks: 30 per minute per project (prevent flooding)
        RateLimiter::for('webhooks', fn (Request $r) =>
            Limit::perMinute(30)->by($r->route('project')?->id ?? $r->ip())
        );
    })
    ->create();
