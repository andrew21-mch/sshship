<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TeamSsoConnection;
use App\Models\User;
use App\Services\AuthLoginNotifier;
use App\Services\Sso\OidcClient;
use App\Services\Sso\TeamSsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SsoAuthController extends Controller
{
    public function __construct(
        private readonly TeamSsoService $sso,
        private readonly OidcClient $oidc,
    ) {}

    public function prompt()
    {
        $obs = rtrim((string) config('stackpilot.observatory_url'), '/');
        if ($obs !== '') {
            return redirect()->away($obs.'/login?sso=1');
        }

        return view('auth.sso', [
            'title' => 'Sign in with SSO',
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $obs = rtrim((string) config('stackpilot.observatory_url'), '/');
        if ($obs !== '') {
            $qs = http_build_query(array_filter([
                'sso' => '1',
                'email' => $request->input('email'),
                'workspace' => $request->input('workspace'),
            ]));

            return redirect()->away($obs.'/login?'.$qs);
        }

        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'workspace' => ['nullable', 'string', 'max:255'],
        ]);

        $email = isset($data['email']) ? strtolower(trim($data['email'])) : '';
        $workspace = isset($data['workspace']) ? trim($data['workspace']) : '';

        $connection = null;
        if ($workspace !== '') {
            $connection = $this->sso->findEnabledByTeamSlug($workspace);
        }
        if (! $connection && $email !== '') {
            $connection = $this->sso->findEnabledByEmail($email);
        }

        if (! $connection) {
            throw ValidationException::withMessages([
                'email' => 'No SSO workspace matched. Use your work email or workspace slug.',
            ]);
        }

        return $this->redirectToIdp($request, $connection);
    }

    public function startForConnection(Request $request, TeamSsoConnection $connection): RedirectResponse
    {
        if (! $connection->enabled) {
            return redirect()->route('sso.prompt')->with('status', 'This SSO connection is disabled.');
        }

        try {
            $this->sso->assertTeamCanUseSso($connection->team);
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'SSO is not available on this plan.';

            return redirect()->route('login')->with('status', $msg);
        }

        return $this->redirectToIdp($request, $connection);
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');
        $error = $request->query('error');

        $failTarget = $this->ssoFailRedirect();

        if (is_string($error) && $error !== '') {
            $desc = (string) $request->query('error_description', $error);

            return redirect()->away($failTarget.'status='.rawurlencode('SSO was cancelled or failed: '.$desc));
        }

        if ($state === '' || $code === '') {
            return redirect()->away($failTarget.'status='.rawurlencode('Invalid SSO callback.'));
        }

        $cacheKey = 'sso.oidc.'.$state;
        $session = Cache::pull($cacheKey);
        if (! is_array($session) || empty($session['connection_id'])) {
            return redirect()->away($failTarget.'status='.rawurlencode('SSO session expired. Start again.'));
        }

        $client = ($session['client'] ?? 'web') === 'observatory' ? 'observatory' : 'web';
        $next = $this->safeNext($session['next'] ?? '/');

        $connection = TeamSsoConnection::query()->with('team')->find($session['connection_id']);
        if (! $connection || ! $connection->enabled) {
            return redirect()->away($failTarget.'status='.rawurlencode('SSO connection is no longer available.'));
        }

        try {
            $redirectUri = route('sso.callback', absolute: true);
            $result = $this->oidc->exchangeCode(
                $connection,
                $code,
                $redirectUri,
                (string) $session['nonce'],
                (string) $session['code_verifier'],
            );
            $user = $this->sso->completeLogin($connection, $result['claims']);
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'SSO sign-in failed.';

            return redirect()->away($failTarget.'status='.rawurlencode($msg));
        } catch (Throwable $e) {
            report($e);

            return redirect()->away($failTarget.'status='.rawurlencode('SSO sign-in failed. Check IdP configuration or try again.'));
        }

        if ($client === 'observatory') {
            return $this->finishObservatorySso($request, $user, $connection, $next);
        }

        return $this->finishWebSso($request, $user, $connection);
    }

    private function finishObservatorySso(
        Request $request,
        User $user,
        TeamSsoConnection $connection,
        string $next,
    ): RedirectResponse {
        $base = rtrim((string) config('stackpilot.observatory_url'), '/');
        if ($base === '') {
            return $this->finishWebSso($request, $user, $connection);
        }

        $require2fa = $connection->enforce_2fa || $user->hasTwoFactorEnabled();
        if ($require2fa && $user->hasTwoFactorEnabled()) {
            $challenge = Str::random(64);
            Cache::put('observatory.2fa.'.$challenge, [
                'user_id' => $user->id,
            ], now()->addMinutes(10));

            return redirect()->away($base.'/login?'.http_build_query([
                'sso_challenge' => $challenge,
                'email' => $user->email,
                'next' => $next !== '/' ? $next : null,
            ]));
        }

        AuditLog::record('auth.login', $user, [
            'via' => 'sso',
            'provider' => $connection->provider,
            'team_id' => $connection->team_id,
            'client' => 'observatory',
            '2fa_setup_required' => $require2fa && ! $user->hasTwoFactorEnabled(),
        ], $user);
        app(AuthLoginNotifier::class)->notify($user, $request, 'sso');

        $code = Str::random(64);
        Cache::put('observatory.handoff.'.$code, [
            'user_id' => $user->id,
            'issued_at' => now()->timestamp,
        ], now()->addSeconds(90));

        return redirect()->away($base.'/auth/handoff?'.http_build_query(array_filter([
            'code' => $code,
            'next' => $next !== '/' ? $next : null,
        ])));
    }

    private function finishWebSso(Request $request, User $user, TeamSsoConnection $connection): RedirectResponse
    {
        $require2fa = $connection->enforce_2fa || $user->hasTwoFactorEnabled();
        if ($require2fa && $user->hasTwoFactorEnabled()) {
            Auth::logout();
            $request->session()->put('2fa.user_id', $user->id);
            $request->session()->put('2fa.remember', false);
            $request->session()->put('2fa.via', 'sso');

            return redirect()->route('two-factor.challenge');
        }
        if ($require2fa && ! $user->hasTwoFactorEnabled()) {
            Auth::login($user);
            $request->session()->regenerate();
            AuditLog::record('auth.login', $user, [
                'via' => 'sso',
                'provider' => $connection->provider,
                'team_id' => $connection->team_id,
                '2fa_setup_required' => true,
            ], $user);

            return redirect()
                ->route('two-factor.show')
                ->with('status', 'This workspace requires two-factor authentication. Enable it to continue.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        AuditLog::record('auth.login', $user, [
            'via' => 'sso',
            'provider' => $connection->provider,
            'team_id' => $connection->team_id,
        ], $user);
        app(AuthLoginNotifier::class)->notify($user, $request, 'sso');

        return redirect()->intended('/dashboard');
    }

    private function redirectToIdp(Request $request, TeamSsoConnection $connection): RedirectResponse
    {
        try {
            $redirectUri = route('sso.callback', absolute: true);
            $auth = $this->oidc->beginAuthorization($connection, $redirectUri);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('sso.prompt')->with('status', 'Could not start SSO: '.$e->getMessage());
        }

        Cache::put('sso.oidc.'.$auth['state'], [
            'connection_id' => $connection->id,
            'nonce' => $auth['nonce'],
            'code_verifier' => $auth['code_verifier'],
            'ip' => $request->ip(),
            'client' => 'web',
        ], now()->addMinutes(10));

        return redirect()->away($auth['authorization_url']);
    }

    private function ssoFailRedirect(): string
    {
        $obs = rtrim((string) config('stackpilot.observatory_url'), '/');
        if ($obs !== '') {
            return $obs.'/login?sso=1&';
        }

        return route('sso.prompt').'?';
    }

    private function safeNext(mixed $raw): string
    {
        if (! is_string($raw) || $raw === '') {
            return '/';
        }
        if (! str_starts_with($raw, '/') || str_starts_with($raw, '//')) {
            return '/';
        }
        if (str_contains($raw, '://') || str_contains($raw, '\\')) {
            return '/';
        }

        return substr($raw, 0, 200);
    }
}
