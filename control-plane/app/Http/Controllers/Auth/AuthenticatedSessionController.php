<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuthLoginNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    private function loginScope(Request $request): string
    {
        return hash('sha256', strtolower(trim((string) $request->input('email', ''))).'|'.$request->ip());
    }

    public function create()
    {
        return view('auth.login', [
            'title' => 'Sign in',
        ]);
    }

    public function store(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $remember = $request->boolean('remember');
        $scope = $this->loginScope($request);
        $lockKey = 'login-lockout:'.$scope;

        // Check if this account is temporarily locked out (10 failures within 15 min)
        if (Cache::has($lockKey)) {
            $seconds = Cache::get($lockKey.':ttl', 900);
            throw ValidationException::withMessages([
                'email' => "Too many failed login attempts. Please try again in "
                    .ceil($seconds / 60)." minute(s) or reset your password.",
            ]);
        }

        // Authenticate without setting the remember cookie yet — 2FA logout would clear it.
        if (! Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ], false)) {
            // Scope failures to the attempted email + source IP so one attacker cannot
            // remotely lock out a victim account for everyone else.
            $failKey   = 'login-fails:'.$scope;
            $failures  = Cache::increment($failKey);
            Cache::put($failKey, $failures, now()->addMinutes(15));

            if ($failures >= 10) {
                // Lock the account for 15 minutes
                Cache::put($lockKey, true, now()->addMinutes(15));
                Cache::put($lockKey.':ttl', 900, now()->addMinutes(15));
                Cache::forget($failKey);

                throw ValidationException::withMessages([
                    'email' => 'Too many failed login attempts. Your account has been locked for 15 minutes.',
                ]);
            }

            return back()
                ->withErrors(['email' => 'The provided credentials do not match our records.'])
                ->withInput($request->only('email', 'remember'));
        }

        // Successful login — clear failure counters
        Cache::forget('login-fails:'.$scope);
        Cache::forget($lockKey);
        Cache::forget($lockKey.':ttl');

        $user = Auth::user();

        if ($blocked = app(\App\Services\Sso\TeamSsoService::class)->passwordLoginBlocked($user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            AuditLog::record('sso.password_blocked', $blocked->team, [
                'user_id' => $user->id,
                'connection_id' => $blocked->id,
            ], $user);

            throw ValidationException::withMessages([
                'email' => 'This workspace requires SSO. Use “Sign in with SSO” with your work email.',
            ]);
        }

        // If 2FA is enabled, log back out and redirect to the challenge
        if ($user->hasTwoFactorEnabled()) {
            Auth::logout();
            $request->session()->put('2fa.user_id', $user->id);
            $request->session()->put('2fa.remember', $remember);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();
        $this->applyRememberMe($request, $user, $remember);

        AuditLog::record('auth.login', $user, ['via' => 'password', 'remember' => $remember], $user);
        app(AuthLoginNotifier::class)->notify($user, $request, 'password');

        return redirect()->intended('/dashboard');
    }

    /**
     * Persist a long-lived session + remember cookie when requested.
     */
    public static function applyRememberMe(Request $request, $user, bool $remember): void
    {
        if (! $remember) {
            Auth::login($user, false);

            return;
        }

        // Keep the idle session alive for 30 days when "Remember me" is checked.
        config(['session.lifetime' => max((int) config('session.lifetime'), 60 * 24 * 30)]);
        Auth::login($user, true);
    }

    public function destroy(Request $request)
    {
        $user = $request->user();
        if ($user) {
            AuditLog::record('auth.logout', $user, [], $user);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}

