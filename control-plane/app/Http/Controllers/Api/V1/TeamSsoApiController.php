<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TeamSsoConnection;
use App\Models\User;
use App\Services\PlanLimits;
use App\Services\Sso\OidcClient;
use App\Services\Sso\TeamSsoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class TeamSsoApiController extends Controller
{
    public function __construct(
        private readonly TeamSsoService $sso,
        private readonly OidcClient $oidc,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $teams = $this->manageableTeams($user)->map(function (Team $team) {
            $limits = PlanLimits::forTeam($team);
            $conn = $this->sso->connectionForTeam($team);

            return [
                'id' => $team->id,
                'name' => $team->name,
                'slug' => $team->slug,
                'plan' => $limits->planLabel(),
                'can_sso' => $limits->can('sso'),
                'sso' => $conn ? $this->connectionPayload($conn, includeSecret: false) : null,
            ];
        })->values();

        return response()->json([
            'teams' => $teams,
            'callback_url' => route('sso.callback', absolute: true),
        ]);
    }

    public function show(Request $request, Team $team): JsonResponse
    {
        $this->authorizeManage($request->user(), $team);
        $limits = PlanLimits::forTeam($team);
        $conn = $this->sso->connectionForTeam($team);

        return response()->json([
            'team' => [
                'id' => $team->id,
                'name' => $team->name,
                'slug' => $team->slug,
                'plan' => $limits->planLabel(),
                'can_sso' => $limits->can('sso'),
            ],
            'connection' => $conn ? $this->connectionPayload($conn, includeSecret: false) : null,
            'callback_url' => route('sso.callback', absolute: true),
            'providers' => TeamSsoConnection::PROVIDERS,
        ]);
    }

    public function store(Request $request, Team $team): JsonResponse
    {
        $this->authorizeManage($request->user(), $team);
        $this->assertCanSso($team);

        if ($this->sso->connectionForTeam($team)) {
            throw ValidationException::withMessages([
                'sso' => ['SSO is already configured for this workspace.'],
            ]);
        }

        $data = $this->validated($request);
        $connection = TeamSsoConnection::query()->create([
            ...$data,
            'team_id' => $team->id,
            'enabled' => false,
            'enforce_sso' => false,
        ]);

        AuditLog::record('sso.configured', $team, [
            'connection_id' => $connection->id,
            'provider' => $connection->provider,
            'issuer' => $connection->issuer,
            'via' => 'observatory',
        ], $request->user());

        return response()->json([
            'connection' => $this->connectionPayload($connection->fresh(), includeSecret: false),
        ], 201);
    }

    public function update(Request $request, Team $team): JsonResponse
    {
        $this->authorizeManage($request->user(), $team);
        $this->assertCanSso($team);

        $connection = $this->sso->connectionForTeam($team);
        if (! $connection) {
            abort(404, 'SSO is not configured.');
        }

        $data = $this->validated($request, requireSecret: false);
        if (empty($data['client_secret'])) {
            unset($data['client_secret']);
        }

        $connection->fill($data)->save();

        AuditLog::record('sso.updated', $team, [
            'connection_id' => $connection->id,
            'provider' => $connection->provider,
            'via' => 'observatory',
        ], $request->user());

        return response()->json([
            'connection' => $this->connectionPayload($connection->fresh(), includeSecret: false),
        ]);
    }

    public function updatePolicy(Request $request, Team $team): JsonResponse
    {
        $this->authorizeManage($request->user(), $team);
        $this->assertCanSso($team);

        $connection = $this->sso->connectionForTeam($team);
        if (! $connection) {
            abort(404, 'SSO is not configured.');
        }

        $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'enforce_sso' => ['sometimes', 'boolean'],
            'enforce_2fa' => ['sometimes', 'boolean'],
            'jit_provisioning' => ['sometimes', 'boolean'],
        ]);

        $enabled = $request->boolean('enabled');
        $enforceSso = $request->boolean('enforce_sso');

        if (($enabled || $enforceSso) && $connection->normalizedDomains() === []) {
            throw ValidationException::withMessages([
                'allowed_email_domains' => ['Add at least one allowed email domain before enabling SSO.'],
            ]);
        }

        $connection->forceFill([
            'enabled' => $enabled,
            'enforce_sso' => $enforceSso,
            'enforce_2fa' => $request->boolean('enforce_2fa'),
            'jit_provisioning' => $request->boolean('jit_provisioning'),
        ])->save();

        AuditLog::record('sso.policy_updated', $team, [
            'connection_id' => $connection->id,
            'enabled' => $enabled,
            'enforce_sso' => $enforceSso,
            'enforce_2fa' => $connection->enforce_2fa,
            'jit_provisioning' => $connection->jit_provisioning,
            'via' => 'observatory',
        ], $request->user());

        return response()->json([
            'connection' => $this->connectionPayload($connection->fresh(), includeSecret: false),
        ]);
    }

    public function test(Request $request, Team $team): JsonResponse
    {
        $this->authorizeManage($request->user(), $team);
        $this->assertCanSso($team);

        $connection = $this->sso->connectionForTeam($team);
        if (! $connection) {
            abort(404, 'SSO is not configured.');
        }

        try {
            $probe = $this->oidc->probe($connection);
            $connection->forceFill(['last_tested_at' => now()])->save();
            AuditLog::record('sso.tested', $team, [
                'connection_id' => $connection->id,
                'jwks_keys' => $probe['jwks_keys'],
                'via' => 'observatory',
            ], $request->user());

            return response()->json([
                'ok' => true,
                'probe' => $probe,
                'connection' => $this->connectionPayload($connection->fresh(), includeSecret: false),
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    public function destroy(Request $request, Team $team): JsonResponse
    {
        $this->authorizeManage($request->user(), $team);
        $connection = $this->sso->connectionForTeam($team);
        if ($connection) {
            AuditLog::record('sso.removed', $team, [
                'connection_id' => $connection->id,
                'provider' => $connection->provider,
                'via' => 'observatory',
            ], $request->user());
            $connection->delete();
        }

        return response()->json(['ok' => true]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, Team>
     */
    private function manageableTeams(User $user)
    {
        $owned = Team::query()->where('owner_id', $user->id)->get();
        $memberTeamIds = TeamMember::query()
            ->where('user_id', $user->id)
            ->whereNotNull('accepted_at')
            ->whereIn('role', [TeamMember::ROLE_ADMIN, TeamMember::ROLE_OWNER])
            ->pluck('team_id');

        $memberTeams = Team::query()->whereIn('id', $memberTeamIds)->get();

        return $owned->merge($memberTeams)->unique('id')->sortBy('name');
    }

    private function authorizeManage(User $user, Team $team): void
    {
        $role = $user->roleInTeam($team);
        abort_unless(in_array($role, [TeamMember::ROLE_OWNER, TeamMember::ROLE_ADMIN], true), 403);
    }

    private function assertCanSso(Team $team): void
    {
        $this->sso->assertTeamCanUseSso($team);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $requireSecret = true): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'provider' => ['required', 'string', Rule::in(TeamSsoConnection::PROVIDERS)],
            'issuer' => ['required', 'url', 'max:500'],
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => [$requireSecret ? 'required' : 'nullable', 'string', 'max:2000'],
            'allowed_email_domains' => ['required'],
            'default_role' => ['required', 'string', Rule::in([
                TeamMember::ROLE_ADMIN,
                TeamMember::ROLE_DEVELOPER,
                TeamMember::ROLE_VIEWER,
            ])],
            'scopes' => ['nullable'],
        ];

        $data = $request->validate($rules);

        $rawDomains = $data['allowed_email_domains'];
        if (is_array($rawDomains)) {
            $domainList = $rawDomains;
        } else {
            $domainList = preg_split('/[\s,;]+/', (string) $rawDomains) ?: [];
        }

        $domains = array_values(array_unique(array_filter(array_map(
            static function ($d): string {
                $d = strtolower(trim((string) $d));
                $d = ltrim($d, '@');

                return $d;
            },
            $domainList
        ), static fn (string $d) => $d !== '' && str_contains($d, '.') && ! str_contains($d, '@'))));

        if ($domains === []) {
            throw ValidationException::withMessages([
                'allowed_email_domains' => ['Enter at least one email domain (e.g. acme.com).'],
            ]);
        }

        $scopes = null;
        if (! empty($data['scopes'])) {
            if (is_array($data['scopes'])) {
                $scopes = array_values(array_filter(array_map('strval', $data['scopes'])));
            } else {
                $scopes = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $data['scopes']) ?: [])));
            }
        }

        return [
            'name' => $data['name'],
            'provider' => $data['provider'],
            'issuer' => rtrim($data['issuer'], '/'),
            'client_id' => $data['client_id'],
            'client_secret' => $data['client_secret'] ?? null,
            'allowed_email_domains' => $domains,
            'default_role' => $data['default_role'],
            'scopes' => $scopes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionPayload(TeamSsoConnection $connection, bool $includeSecret): array
    {
        $payload = [
            'id' => $connection->id,
            'name' => $connection->name,
            'provider' => $connection->provider,
            'issuer' => $connection->issuer,
            'client_id' => $connection->client_id,
            'has_client_secret' => filled($connection->client_secret),
            'allowed_email_domains' => $connection->normalizedDomains(),
            'enabled' => (bool) $connection->enabled,
            'enforce_sso' => (bool) $connection->enforce_sso,
            'enforce_2fa' => (bool) $connection->enforce_2fa,
            'jit_provisioning' => (bool) $connection->jit_provisioning,
            'default_role' => $connection->default_role,
            'scopes' => $connection->scopes,
            'last_tested_at' => $connection->last_tested_at?->toIso8601String(),
        ];

        if ($includeSecret) {
            $payload['client_secret'] = $connection->client_secret;
        }

        return $payload;
    }
}
