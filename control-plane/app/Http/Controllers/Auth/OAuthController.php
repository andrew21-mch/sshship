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

        return $driver->stateless()->redirect();
    }

    /**
     * Handle provider callback.
     */
    public function callback(Request $request, string $provider): RedirectResponse
    {
        /** @var mixed $driver */
        $driver = Socialite::driver($provider);
        /** @var SocialiteUser $social */
        $social = $driver->stateless()->user();

        $providerUserId = (string) $social->getId();
        $email = $social->getEmail();
        $name = $this->displayName($social, $email);
        $avatar = $social->getAvatar();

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

            Auth::login($acct->user);
            $request->session()->regenerate();
            AuditLog::record('auth.login', $acct->user, ['via' => $provider], $acct->user);
            app(AuthLoginNotifier::class)->notify($acct->user, $request, $provider);

            return redirect()->route('dashboard');
        }

        // 2) Auto-link by email match (if present).
        if (is_string($email) && $email !== '') {
            $existing = User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->first();
            if ($existing) {
                OAuthAccount::query()->create([
                    'user_id' => $existing->id,
                    'provider' => $provider,
                    'provider_user_id' => $providerUserId,
                    'email' => $email,
                    'avatar_url' => is_string($avatar) ? $avatar : null,
                ]);

                Auth::login($existing);
                $request->session()->regenerate();
                AuditLog::record('auth.login', $existing, ['via' => $provider], $existing);
                app(AuthLoginNotifier::class)->notify($existing, $request, $provider);

                return redirect()->route('dashboard');
            }
        }

        // 3) Create new user and attach OAuth identity.
        if (! is_string($email) || $email === '') {
            return redirect()->route('login')->with('status', 'Unable to sign in: provider did not return an email address.');
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            // Random password: user signs in via OAuth; they can set a password later via reset flow.
            'password' => Str::random(64),
        ]);

        if ($this->providerEmailVerified($provider, $social)) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        event(new Registered($user));

        OAuthAccount::query()->create([
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            'email' => $email,
            'avatar_url' => is_string($avatar) ? $avatar : null,
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        // If email is not verified, send them to the normal verification notice.
        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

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
            // GitHub OAuth user payload does not always include verified email. If we got an email at all,
            // we treat it as verified for the purposes of skipping email verification in local setups.
            return is_string($social->getEmail()) && $social->getEmail() !== '';
        }

        return false;
    }
}

