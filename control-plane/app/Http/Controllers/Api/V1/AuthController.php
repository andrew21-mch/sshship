<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\AuthLoginNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        $token = $user->createToken('observatory', ['*'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
        ], 201);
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
        if ($user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages([
                'email' => ['Password-based API login is disabled for accounts with two-factor authentication. Create a personal access token from the dashboard instead.'],
            ]);
        }

        // Issue the token first. Audit / login-alert side effects must never 500 the response
        // (PersonalAccessToken::created also audits; that observer is fail-open in AppServiceProvider).
        $token = $user->createToken('observatory', ['*'])->plainTextToken;

        try {
            AuditLog::record('auth.login', $user, ['via' => 'observatory_api'], $user);
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            app(AuthLoginNotifier::class)->notify($user, $request, 'api');
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
        ]);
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

        return response()->json([
            'user' => $this->userPayload($user),
            'plan' => $limits->planLabel(),
            'features' => [
                'metrics' => $limits->can('metrics'),
                'api_tokens' => $limits->can('api_tokens'),
            ],
            'auth' => [
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'token_name' => $tokenName,
                'abilities' => $tokenAbilities,
                'can_read_metrics' => $user->tokenCan('read') || $user->tokenCan('deploy') || $user->tokenCan('admin') || $user->tokenCan('*'),
            ],
            'links' => [
                'dashboard' => config('app.url'),
                'api_tokens' => rtrim((string) config('app.url'), '/').'/tokens',
            ],
        ]);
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
}
