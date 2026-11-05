<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PersonalAccessToken;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Rules\NoUrlInName;
use App\Rules\ValidTurnstileToken;
use App\Services\AuthLoginNotifier;
use App\Services\PlanLimits;
use App\Services\Sso\TeamSsoService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', new NoUrlInName],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'website' => ['prohibited'],
            'cf-turnstile-response' => [
                Rule::requiredIf(config('services.turnstile.enabled')),
                new ValidTurnstileToken,
            ],
        ]);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        event(new Registered($user));

        return response()->json([
            'message' => 'Account created. Verify your email before signing in to the API.',
        ], 202);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! is_string($user->password) || $user->password === '' || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid credentials.'],
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => ['Please verify your email address before signing in to the API.'],
            ]);
        }

        if ($blocked = app(TeamSsoService::class)->passwordLoginBlocked($user)) {
            AuditLog::record('sso.password_blocked', $blocked->team, [
                'user_id' => $user->id,
                'connection_id' => $blocked->id,
                'via' => 'observatory_api',
            ], $user);

            throw ValidationException::withMessages([
                'email' => ['This workspace requires SSO. Use Sign in with SSO on Observatory.'],
            ]);
        }

        if ($user->hasTwoFactorEnabled()) {
            $challenge = Str::random(64);
            Cache::put('observatory.2fa.'.$challenge, [
                'user_id' => $user->id,
            ], now()->addMinutes(10));

            return response()->json([
                'two_factor_required' => true,
                'challenge_token' => $challenge,
                'message' => 'Enter the code from your authenticator app (or a recovery code).',
            ]);
        }

        return $this->tokenResponse($user, 'observatory_api', $request);
    }

    public function loginTwoFactor(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string', 'max:128'],
            'code' => ['required', 'string', 'max:64'],
        ]);

        $cacheKey = 'observatory.2fa.'.$data['challenge_token'];
        $payload = Cache::get($cacheKey);
        if (! is_array($payload) || empty($payload['user_id'])) {
            throw ValidationException::withMessages([
                'code' => ['This challenge has expired. Sign in again.'],
            ]);
        }

        $user = User::query()->find($payload['user_id']);
        if (! $user || ! $user->hasTwoFactorEnabled()) {
            Cache::forget($cacheKey);
            throw ValidationException::withMessages([
                'code' => ['This challenge has expired. Sign in again.'],
            ]);
        }

        $code = str_replace(['-', ' '], '', trim($data['code']));
        $via = null;

        try {
            $secret = decrypt($user->two_factor_secret);
            if (is_string($secret) && $secret !== '' && (new Google2FA)->verifyKey($secret, $code)) {
                $via = 'totp';
            }
        } catch (\Throwable) {
            // Fall through to recovery codes / invalid.
        }

        if ($via === null) {
            $codes = $user->twoFactorRecoveryCodes();
            $normalizedInput = strtoupper($code);
            $match = collect($codes)->first(
                fn ($c) => str_replace(['-', ' '], '', strtoupper((string) $c)) === $normalizedInput
            );
            if ($match !== null) {
                $via = 'recovery_code';
                $matchNorm = str_replace(['-', ' '], '', strtoupper((string) $match));
                $remaining = array_values(array_filter(
                    $codes,
                    fn ($c) => str_replace(['-', ' '], '', strtoupper((string) $c)) !== $matchNorm
                ));
                $user->forceFill([
                    'two_factor_recovery_codes' => encrypt(json_encode($remaining)),
                ])->save();
            }
        }

        if ($via === null) {
            throw ValidationException::withMessages([
                'code' => ['Invalid code or recovery code.'],
            ]);
        }

        Cache::forget($cacheKey);

        return $this->tokenResponse($user, $via === 'totp' ? 'observatory_totp' : 'observatory_recovery', $request);
    }

    /**
     * Exchange a one-time dashboard handoff code for an Observatory Sanctum token.
     * Session 2FA already happened on the main app — no second challenge here.
     */
    public function handoff(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:128'],
        ]);

        $cacheKey = 'observatory.handoff.'.$data['code'];
        $payload = Cache::pull($cacheKey);

        if (! is_array($payload) || empty($payload['user_id'])) {
            throw ValidationException::withMessages([
                'code' => ['This handoff link has expired or was already used. Open Observatory again from the dashboard.'],
            ]);
        }

        $user = User::query()->find($payload['user_id']);
        if (! $user) {
            throw ValidationException::withMessages([
                'code' => ['This handoff link is no longer valid.'],
            ]);
        }

        $abilities = ['*'];
        if (isset($payload['abilities']) && is_array($payload['abilities']) && $payload['abilities'] !== []) {
            $abilities = array_values(array_filter($payload['abilities'], 'is_string'));
        }

        return $this->tokenResponse($user, 'observatory_handoff', $request, notify: false, abilities: $abilities);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $limits = $user->planLimits();
        $accessToken = $user->currentAccessToken();

        // PersonalAccessToken has name/abilities; TransientToken (SPA session) does not.
        $tokenName = is_object($accessToken) && isset($accessToken->name)
            ? (string) $accessToken->name
            : null;
        $tokenAbilities = is_object($accessToken) && isset($accessToken->abilities) && is_array($accessToken->abilities)
            ? $accessToken->abilities
            : [];

        $canManageSso = $this->userCanManageAnySso($user);

        return response()->json([
            'user' => $this->userPayload($user),
            'plan' => $limits->planLabel(),
            'features' => [
                'metrics' => $limits->can('metrics'),
                'alerts' => $limits->can('alerts'),
                'api_tokens' => $limits->can('api_tokens'),
                'docker_monitoring' => $limits->can('docker_monitoring'),
                'sso' => $canManageSso,
                'teams' => $limits->can('teams'),
            ],
            'auth' => [
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'token_name' => $tokenName,
                'abilities' => $tokenAbilities,
                'can_read_metrics' => $user->tokenCan('read') || $user->tokenCan('deploy') || $user->tokenCan('admin') || $user->tokenCan('*'),
                'sso_2fa_required' => (bool) app(TeamSsoService::class)->enforcedTwoFactorRequired($user),
            ],
            'links' => [
                'dashboard' => config('app.url'),
                'api_tokens' => rtrim((string) config('app.url'), '/').'/tokens',
                'observatory' => rtrim((string) config('stackpilot.observatory_url'), '/') ?: null,
                'two_factor' => rtrim((string) config('app.url'), '/').'/two-factor',
            ],
        ]);
    }

    private function userCanManageAnySso(User $user): bool
    {
        $teamIds = Team::query()->where('owner_id', $user->id)->pluck('id')
            ->merge(
                TeamMember::query()
                    ->where('user_id', $user->id)
                    ->whereNotNull('accepted_at')
                    ->whereIn('role', [TeamMember::ROLE_ADMIN, TeamMember::ROLE_OWNER])
                    ->pluck('team_id')
            )
            ->unique()
            ->filter();

        foreach ($teamIds as $teamId) {
            $team = Team::query()->find($teamId);
            if ($team && PlanLimits::forTeam($team)->can('sso')) {
                return true;
            }
        }

        return false;
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();
        if ($token instanceof PersonalAccessToken || $token instanceof SanctumPersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ];
    }

    /**
     * @param  list<string>  $abilities
     */
    private function tokenResponse(User $user, string $via, Request $request, int $status = 200, bool $notify = true, array $abilities = ['*']): JsonResponse
    {
        $token = $user->createToken('observatory', $abilities)->plainTextToken;

        try {
            AuditLog::record('auth.login', $user, ['via' => $via], $user);
        } catch (\Throwable $e) {
            report($e);
        }

        if ($notify) {
            try {
                $notifyVia = match ($via) {
                    'observatory_totp' => 'totp',
                    'observatory_recovery' => 'recovery_code',
                    'observatory_handoff' => 'handoff',
                    default => 'api',
                };
                app(AuthLoginNotifier::class)->notify($user, $request, $notifyVia);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
        ], $status);
    }
}
