<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TeamSsoConnection;
use App\Services\PlanLimits;
use App\Services\Sso\OidcClient;
use App\Services\Sso\TeamSsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class TeamSsoWebController extends Controller
{
    public function __construct(
        private readonly TeamSsoService $sso,
        private readonly OidcClient $oidc,
    ) {}

    public function edit(Request $request, Team $team)
    {
        $this->authorizeTeamOwnerOrAdmin($request, $team);

        $obs = rtrim((string) config('stackpilot.observatory_url'), '/');
        if ($obs !== '') {
            return redirect()->away($obs.'/settings/sso?team='.$team->id);
        }

        if ($redirect = $this->requireSsoPlan($team)) {
            return $redirect;
        }

        $connection = $this->sso->connectionForTeam($team);

        return view('teams.sso', [
            'title' => $team->name.' · SSO',
            'team' => $team,
            'connection' => $connection,
            'teamLimits' => PlanLimits::forTeam($team),
            'myRole' => $request->user()->roleInTeam($team),
            'callbackUrl' => route('sso.callback', absolute: true),
        ]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $this->authorizeTeamOwnerOrAdmin($request, $team);
        if ($redirect = $this->requireSsoPlan($team)) {
            return $redirect;
        }

        if ($this->sso->connectionForTeam($team)) {
            return redirect()->route('teams.sso.edit', $team)->with('error', 'SSO is already configured for this workspace.');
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
        ], $request->user());

        return redirect()->route('teams.sso.edit', $team)->with('status', 'SSO connection created. Test it, then enable.');
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        $this->authorizeTeamOwnerOrAdmin($request, $team);
        if ($redirect = $this->requireSsoPlan($team)) {
            return $redirect;
        }

        $connection = $this->sso->connectionForTeam($team);
        if (! $connection) {
            return redirect()->route('teams.sso.edit', $team);
        }

        $data = $this->validated($request, requireSecret: false);
        if (empty($data['client_secret'])) {
            unset($data['client_secret']);
        }

        $connection->fill($data)->save();

        AuditLog::record('sso.updated', $team, [
            'connection_id' => $connection->id,
            'provider' => $connection->provider,
        ], $request->user());

        return redirect()->route('teams.sso.edit', $team)->with('status', 'SSO settings saved.');
    }

    public function updatePolicy(Request $request, Team $team): RedirectResponse
    {
        $this->authorizeTeamOwnerOrAdmin($request, $team);
        if ($redirect = $this->requireSsoPlan($team)) {
            return $redirect;
        }

        $connection = $this->sso->connectionForTeam($team);
        if (! $connection) {
            return redirect()->route('teams.sso.edit', $team);
        }

        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'enforce_sso' => ['sometimes', 'boolean'],
            'enforce_2fa' => ['sometimes', 'boolean'],
            'jit_provisioning' => ['sometimes', 'boolean'],
        ]);

        $enabled = $request->boolean('enabled');
        $enforceSso = $request->boolean('enforce_sso');

        if ($enabled || $enforceSso) {
            if ($connection->normalizedDomains() === []) {
                return back()->with('error', 'Add at least one allowed email domain before enabling SSO.');
            }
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
        ], $request->user());

        return redirect()->route('teams.sso.edit', $team)->with('status', 'SSO policy updated.');
    }

    public function test(Request $request, Team $team): RedirectResponse
    {
        $this->authorizeTeamOwnerOrAdmin($request, $team);
        if ($redirect = $this->requireSsoPlan($team)) {
            return $redirect;
        }

        $connection = $this->sso->connectionForTeam($team);
        if (! $connection) {
            return redirect()->route('teams.sso.edit', $team);
        }

        try {
            $probe = $this->oidc->probe($connection);
            $connection->forceFill(['last_tested_at' => now()])->save();
            AuditLog::record('sso.tested', $team, [
                'connection_id' => $connection->id,
                'jwks_keys' => $probe['jwks_keys'],
            ], $request->user());

            return redirect()->route('teams.sso.edit', $team)->with(
                'status',
                'Discovery OK · '.$probe['jwks_keys'].' JWKS key(s) · auth '.$probe['authorization_endpoint']
            );
        } catch (Throwable $e) {
            return redirect()->route('teams.sso.edit', $team)->with('error', 'Test failed: '.$e->getMessage());
        }
    }

    public function destroy(Request $request, Team $team): RedirectResponse
    {
        $this->authorizeTeamOwnerOrAdmin($request, $team);
        $connection = $this->sso->connectionForTeam($team);
        if ($connection) {
            AuditLog::record('sso.removed', $team, [
                'connection_id' => $connection->id,
                'provider' => $connection->provider,
            ], $request->user());
            $connection->delete();
        }

        return redirect()->route('teams.show', $team)->with('status', 'SSO connection removed.');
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
            'allowed_email_domains' => ['required', 'string', 'max:2000'],
            'default_role' => ['required', 'string', Rule::in([
                TeamMember::ROLE_ADMIN,
                TeamMember::ROLE_DEVELOPER,
                TeamMember::ROLE_VIEWER,
            ])],
            'scopes' => ['nullable', 'string', 'max:500'],
        ];

        $data = $request->validate($rules);

        $domains = preg_split('/[\s,;]+/', strtolower($data['allowed_email_domains'])) ?: [];
        $domains = array_values(array_unique(array_filter(array_map(
            static function (string $d): string {
                $d = trim($d);
                $d = ltrim($d, '@');

                return $d;
            },
            $domains
        ), static fn (string $d) => $d !== '' && str_contains($d, '.') && ! str_contains($d, '@'))));

        if ($domains === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'allowed_email_domains' => 'Enter at least one email domain (e.g. acme.com).',
            ]);
        }

        $scopes = null;
        if (! empty($data['scopes'])) {
            $scopes = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $data['scopes']) ?: [])));
        }

        $issuer = rtrim($data['issuer'], '/');

        return [
            'name' => $data['name'],
            'provider' => $data['provider'],
            'issuer' => $issuer,
            'client_id' => $data['client_id'],
            'client_secret' => $data['client_secret'] ?? null,
            'allowed_email_domains' => $domains,
            'default_role' => $data['default_role'],
            'scopes' => $scopes,
        ];
    }

    private function authorizeTeamOwnerOrAdmin(Request $request, Team $team): void
    {
        $user = $request->user();
        $role = $user->roleInTeam($team);
        abort_unless(in_array($role, [TeamMember::ROLE_OWNER, TeamMember::ROLE_ADMIN], true), 403);
    }

    private function requireSsoPlan(Team $team): ?RedirectResponse
    {
        try {
            $this->sso->assertTeamCanUseSso($team);
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first()
                ?: PlanLimits::forTeam($team)->upgradeMessage('sso');

            return redirect()->route('teams.show', $team)->with('plan_error', $msg);
        }

        return null;
    }
}
