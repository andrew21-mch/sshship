<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OAuthAccount;
use App\Models\User;
use App\Services\AuthLoginNotifier;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;

class OAuthController extends Controller
{
    /**
     * Redirect to the OAuth provider (google/github).
     */
    public function redirect(string $provider): RedirectResponse
    {
        /** @var mixed $driver */
        $driver = Socialite::driver($provider);

        return $driver->redirect();
    }

    /**
     * Handle provider callback.
     */
    public function callback(Request $request, string $provider): RedirectResponse
    {
        /** @var mixed $driver */
        $driver = Socialite::driver($provider);
        try {
            /** @var SocialiteUser $social */
            $social = $driver->user();
        } catch (\Throwable) {
            return redirect()->route('login')->with('status', 'OAuth sign-in failed. Please try again.');
        }

        $providerUserId = (string) $social->getId();
        $email = $social->getEmail();
        $name = $this->displayName($social, $email);
        $avatar = $social->getAvatar();
        $providerVerified = $this->providerEmailVerified($provider, $social);

        // 1) Existing OAuth identity.
        $acct = OAuthAccount::query()
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();
        if ($acct) {
            $acct->update([
                'email' => is_string($email) && $email !== '' ? $email : $acct->email,
                'avatar_url' => is_string($avatar) && $avatar !== '' ? $avatar : $acct->avatar_url,
            ]);

            return $this->finishLogin($request, $acct->user, $provider);
        }

        // 2) Existing local account with same email: require a verified provider identity.
        if (is_string($email) && $email !== '') {
            $existing = User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->first();
            if ($existing) {
                if (! $providerVerified) {
                    return redirect()
                        ->route('login')
                        ->with('status', 'This provider did not return a verified email address. Sign in with your password first to protect the existing account.');
                }

                OAuthAccount::query()->create([
                    'user_id' => $existing->id,
                    'provider' => $provider,
                    'provider_user_id' => $providerUserId,
                    'email' => $email,
                    'avatar_url' => is_string($avatar) ? $avatar : null,
                ]);

                return $this->finishLogin($request, $existing, $provider);
            }
        }

        // 3) Create new user and attach OAuth identity.
        if (! is_string($email) || $email === '') {
            return redirect()->route('login')->with('status', 'Unable to sign in: provider did not return an email address.');
        }

        if (! $providerVerified) {
            return redirect()->route('login')->with('status', 'This provider did not return a verified email address. Verify your email with the provider and try again.');
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            // Random password: user signs in via OAuth; they can set a password later via reset flow.
            'password' => Str::random(64),
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();

        event(new Registered($user));

        OAuthAccount::query()->create([
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            'email' => $email,
            'avatar_url' => is_string($avatar) ? $avatar : null,
        ]);

        return $this->finishLogin($request, $user, $provider);
    }

    private function finishLogin(Request $request, User $user, string $provider): RedirectResponse
    {
        if ($blocked = app(\App\Services\Sso\TeamSsoService::class)->passwordLoginBlocked($user)) {
            AuditLog::record('sso.oauth_blocked', $blocked->team, [
                'user_id' => $user->id,
                'connection_id' => $blocked->id,
                'via' => $provider,
            ], $user);

            return redirect()
                ->route('sso.prompt')
                ->with('status', 'This workspace requires enterprise SSO. Continue with your work email below.');
        }

        if ($user->hasTwoFactorEnabled()) {
            Auth::logout();
            $request->session()->put('2fa.user_id', $user->id);
            $request->session()->put('2fa.remember', false);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user);
        $request->session()->regenerate();
        AuditLog::record('auth.login', $user, ['via' => $provider], $user);
        app(AuthLoginNotifier::class)->notify($user, $request, $provider);

        return redirect()->route('dashboard');
    }

    private function displayName(SocialiteUser $social, ?string $email): string
    {
        $name = $social->getName();
        if (is_string($name) && trim($name) !== '') {
            return trim($name);
        }
        $nick = $social->getNickname();
        if (is_string($nick) && trim($nick) !== '') {
            return trim($nick);
        }
        if (is_string($email) && str_contains($email, '@')) {
            return Str::title(str_replace(['.', '_', '-'], ' ', Str::before($email, '@')));
        }
        return 'User';
    }

    private function providerEmailVerified(string $provider, SocialiteUser $social): bool
    {
        // Socialite normalizes some providers, but verified flags vary by provider.
        $raw = $social instanceof SocialiteTwoUser ? $social->getRaw() : null;
        if (! is_array($raw)) {
            return false;
        }

        if ($provider === 'google') {
            return ($raw['email_verified'] ?? false) === true;
        }

        if ($provider === 'github') {
            // GitHub's /user payload has no verified flag. With the user:email scope, Socialite
            // replaces the email with the one from /user/emails, returning only the primary
            // *verified* address (null otherwise), so a non-empty email here is a verified one.
            $email = $social->getEmail();

            return is_string($email) && $email !== '';
        }

        return false;
    }
}
