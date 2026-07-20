<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class TwoFactorController extends Controller
{
    private Google2FA $g2fa;

    public function __construct()
    {
        $this->g2fa = new Google2FA();
    }

    /** Show the 2FA setup / status page */
    public function show(Request $request)
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return view('two-factor.show', [
                'enabled'       => true,
                'recoveryCodes' => $user->twoFactorRecoveryCodes(),
            ]);
        }

        // Generate a fresh secret for setup
        if (! $request->session()->has('2fa_setup_secret')) {
            $request->session()->put('2fa_setup_secret', $this->g2fa->generateSecretKey());
        }
        $secret = $request->session()->get('2fa_setup_secret');
        $qrUrl  = $this->g2fa->getQRCodeUrl(
            config('app.name', 'StackPilot'),
            $user->email,
            $secret,
        );

        $svg = $this->generateQrSvg($qrUrl);

        return view('two-factor.show', [
            'enabled' => false,
            'secret'  => $secret,
            'qrSvg'   => $svg,
        ]);
    }

    /** Enable 2FA after user confirms the TOTP code */
    public function enable(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'digits:6']]);

        $secret = $request->session()->get('2fa_setup_secret');
        if (! $secret) {
            return back()->withErrors(['code' => 'Session expired, please refresh.']);
        }

        $valid = $this->g2fa->verifyKey($secret, $request->code);
        if (! $valid) {
            return back()->withErrors(['code' => 'Invalid code. Make sure your authenticator clock is synced.']);
        }

        $recoveryCodes = Collection::times(8, fn () => strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4)));

        // Don't rely on mass assignment for security-sensitive fields.
        $user = $request->user();
        $user->forceFill([
            'two_factor_secret'         => encrypt($secret),
            'two_factor_recovery_codes' => encrypt($recoveryCodes->toJson()),
            'two_factor_confirmed_at'   => now(),
        ])->save();

        $request->session()->forget('2fa_setup_secret');
        $request->session()->put('show_recovery_codes', true);

        return redirect()->route('two-factor.show')
            ->with('status', 'Two-factor authentication enabled.');
    }

    /** Disable 2FA */
    public function disable(Request $request)
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $request->user()->forceFill([
            'two_factor_secret'         => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at'   => null,
        ])->save();

        AuditLog::record('auth.two_factor_disabled', $request->user(), [], $request->user());

        return redirect()->route('two-factor.show')
            ->with('status', 'Two-factor authentication disabled.');
    }

    /** Show the challenge page during login */
    public function challenge()
    {
        if (! session()->has('2fa.user_id')) {
            return redirect()->route('login');
        }
        return view('two-factor.challenge');
    }

    /** Verify the challenge code */
    public function verify(Request $request)
    {
        $request->validate(['code' => ['required', 'string']]);

        $userId = session('2fa.user_id');
        if (! $userId) {
            return redirect()->route('login');
        }

        $user   = \App\Models\User::findOrFail($userId);
        $code   = str_replace('-', '', trim($request->code));
        $secret = decrypt($user->two_factor_secret);

        // Check TOTP code
        if ($this->g2fa->verifyKey($secret, $code)) {
            $remember = (bool) session('2fa.remember', false);
            session()->forget(['2fa.user_id', '2fa.remember']);
            $request->session()->regenerate();
            \App\Http\Controllers\Auth\AuthenticatedSessionController::applyRememberMe($request, $user, $remember);
            AuditLog::record('auth.login', $user, ['via' => 'totp', 'remember' => $remember], $user);
            app(\App\Services\AuthLoginNotifier::class)->notify($user, $request, 'totp');

            return redirect()->intended('/dashboard');
        }

        // Check recovery codes
        $codes = $user->twoFactorRecoveryCodes();
        if (in_array(strtoupper($code), array_map('strtoupper', $codes), true)) {
            // Remove used recovery code
            $remaining = array_values(array_filter($codes, fn ($c) => strtoupper($c) !== strtoupper($code)));
            $user->update(['two_factor_recovery_codes' => encrypt(json_encode($remaining))]);

            $remember = (bool) session('2fa.remember', false);
            session()->forget(['2fa.user_id', '2fa.remember']);
            $request->session()->regenerate();
            \App\Http\Controllers\Auth\AuthenticatedSessionController::applyRememberMe($request, $user, $remember);
            AuditLog::record('auth.login', $user, ['via' => 'recovery_code', 'remember' => $remember], $user);
            app(\App\Services\AuthLoginNotifier::class)->notify($user, $request, 'recovery_code');

            return redirect()->intended('/dashboard');
        }

        return back()->withErrors(['code' => 'Invalid code or recovery code.']);
    }

    private function generateQrSvg(string $url): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(200),
            new SvgImageBackEnd(),
        );
        $writer = new Writer($renderer);
        return $writer->writeString($url);
    }
}
