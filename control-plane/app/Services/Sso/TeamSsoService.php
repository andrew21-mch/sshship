<?php

namespace App\Services\Sso;

use App\Models\AuditLog;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TeamSsoConnection;
use App\Models\TeamSsoIdentity;
use App\Models\User;
use App\Services\PlanLimits;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Resolves IdP connections, provisions users into teams, and enforces SSO policy.
 */
final class TeamSsoService
{
    public function connectionForTeam(Team $team): ?TeamSsoConnection
    {
        return TeamSsoConnection::query()->where('team_id', $team->id)->first();
    }

    public function assertTeamCanUseSso(Team $team): void
    {
        if (PlanLimits::forTeam($team)->cannot('sso')) {
            throw ValidationException::withMessages([
                'sso' => PlanLimits::forTeam($team)->upgradeMessage('sso'),
            ]);
        }
    }

    /**
     * Find an enabled connection whose allowlist includes this email domain.
     */
    public function findEnabledByEmail(string $email): ?TeamSsoConnection
    {
        $email = strtolower(trim($email));
        if ($email === '' || ! str_contains($email, '@')) {
            return null;
        }

        $candidates = TeamSsoConnection::query()
            ->where('enabled', true)
            ->with('team')
            ->get();

        $matches = [];
        foreach ($candidates as $conn) {
            if (! $conn->emailAllowed($email)) {
                continue;
            }
            $team = $conn->team;
            if (! $team || PlanLimits::forTeam($team)->cannot('sso')) {
                continue;
            }
            $matches[] = $conn;
        }

        // Ambiguous domain → require workspace slug at the SSO prompt.
        return count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * Whether this user must finish app 2FA setup (workspace enforce_2fa).
     */
    public function enforcedTwoFactorRequired(User $user): ?TeamSsoConnection
    {
        if ($user->hasTwoFactorEnabled()) {
            return null;
        }

        $teamIds = TeamMember::query()
            ->where('user_id', $user->id)
            ->whereNotNull('accepted_at')
            ->pluck('team_id');

        if ($teamIds->isEmpty() && $user->current_team_id) {
            $teamIds = collect([$user->current_team_id]);
        }

        $owned = Team::query()->where('owner_id', $user->id)->pluck('id');
        $teamIds = $teamIds->merge($owned)->unique()->filter();

        foreach ($teamIds as $teamId) {
            $conn = TeamSsoConnection::query()
                ->where('team_id', $teamId)
                ->where('enabled', true)
                ->where('enforce_2fa', true)
                ->first();
            if (! $conn) {
                continue;
            }
            $team = Team::query()->find($teamId);
            if (! $team || PlanLimits::forTeam($team)->cannot('sso')) {
                continue;
            }
            if ($conn->emailAllowed($user->email)) {
                return $conn;
            }
        }

        return null;
    }

    public function findEnabledByTeamSlug(string $slug): ?TeamSsoConnection
    {
        $team = Team::query()->where('slug', $slug)->first();
        if (! $team) {
            return null;
        }
        $conn = $this->connectionForTeam($team);
        if (! $conn || ! $conn->enabled) {
            return null;
        }
        if (PlanLimits::forTeam($team)->cannot('sso')) {
            return null;
        }

        return $conn;
    }

    /**
     * Whether this user must use SSO for password / consumer OAuth login.
     */
    public function passwordLoginBlocked(User $user): ?TeamSsoConnection
    {
        $teamIds = TeamMember::query()
            ->where('user_id', $user->id)
            ->whereNotNull('accepted_at')
            ->pluck('team_id');

        if ($teamIds->isEmpty() && $user->current_team_id) {
            $teamIds = collect([$user->current_team_id]);
        }

        // Also include owned teams
        $owned = Team::query()->where('owner_id', $user->id)->pluck('id');
        $teamIds = $teamIds->merge($owned)->unique()->filter();

        foreach ($teamIds as $teamId) {
            $conn = TeamSsoConnection::query()
                ->where('team_id', $teamId)
                ->where('enabled', true)
                ->where('enforce_sso', true)
                ->first();
            if (! $conn) {
                continue;
            }
            $team = Team::query()->find($teamId);
            if (! $team || PlanLimits::forTeam($team)->cannot('sso')) {
                continue;
            }
            // Only enforce if the user's email is in the allowlist (contractors on personal email exempt)
            if ($conn->emailAllowed($user->email)) {
                return $conn;
            }
        }

        return null;
    }

    /**
     * Complete SSO login: map identity → user, ensure team membership, set current team.
     *
     * @param  array<string, mixed>  $claims
     */
    public function completeLogin(TeamSsoConnection $connection, array $claims): User
    {
        $team = $connection->team;
        if (! $team) {
            throw new RuntimeException('SSO connection has no team.');
        }
        $this->assertTeamCanUseSso($team);

        $sub = (string) $claims['sub'];
        $email = $this->extractEmail($claims);
        $emailVerified = $this->emailVerified($claims);

        if ($email === null) {
            throw ValidationException::withMessages([
                'sso' => 'Your identity provider did not return an email address.',
            ]);
        }
        if (! $emailVerified) {
            throw ValidationException::withMessages([
                'sso' => 'Your identity provider email is not verified.',
            ]);
        }
        if (! $connection->emailAllowed($email)) {
            throw ValidationException::withMessages([
                'sso' => 'Your email domain is not allowed for this workspace SSO.',
            ]);
        }

        return DB::transaction(function () use ($connection, $team, $sub, $email, $claims) {
            $identity = TeamSsoIdentity::query()
                ->where('team_sso_connection_id', $connection->id)
                ->where('subject', $sub)
                ->first();

            if ($identity) {
                $user = $identity->user;
                if (! $user) {
                    throw new RuntimeException('SSO identity is orphaned.');
                }
                $identity->forceFill([
                    'email' => $email,
                    'last_login_at' => now(),
                ])->save();
                $this->ensureMembership($team, $user, $connection->default_role);
                $user->forceFill(['current_team_id' => $team->id])->save();

                return $user->fresh();
            }

            $user = User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->first();

            if (! $user) {
                if (! $connection->jit_provisioning) {
                    throw ValidationException::withMessages([
                        'sso' => 'No account exists for this email. Ask a workspace admin to invite you first.',
                    ]);
                }

                $user = User::query()->create([
                    'name' => $this->displayName($claims, $email),
                    'email' => $email,
                    'password' => Str::random(64),
                    'email_verified_at' => now(),
                    'current_team_id' => $team->id,
                ]);
                event(new Registered($user));
            } else {
                if (! $user->hasVerifiedEmail()) {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }
            }

            TeamSsoIdentity::query()->create([
                'team_sso_connection_id' => $connection->id,
                'user_id' => $user->id,
                'subject' => $sub,
                'email' => $email,
                'last_login_at' => now(),
            ]);

            $this->ensureMembership($team, $user, $connection->default_role);
            $user->forceFill(['current_team_id' => $team->id])->save();

            AuditLog::record('sso.identity_linked', $team, [
                'connection_id' => $connection->id,
                'user_id' => $user->id,
                'provider' => $connection->provider,
            ], $user);

            return $user->fresh();
        });
    }

    private function ensureMembership(Team $team, User $user, string $defaultRole): void
    {
        if ((int) $team->owner_id === (int) $user->id) {
            return;
        }

        $member = TeamMember::query()
            ->where('team_id', $team->id)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereRaw('LOWER(invite_email) = ?', [Str::lower($user->email)]);
            })
            ->first();

        if ($member) {
            $member->forceFill([
                'user_id' => $user->id,
                'accepted_at' => $member->accepted_at ?? now(),
                'invite_token' => null,
                'invite_expires_at' => null,
            ])->save();

            return;
        }

        $role = in_array($defaultRole, [
            TeamMember::ROLE_ADMIN,
            TeamMember::ROLE_DEVELOPER,
            TeamMember::ROLE_VIEWER,
        ], true) ? $defaultRole : TeamMember::ROLE_DEVELOPER;

        TeamMember::query()->create([
            'team_id' => $team->id,
            'user_id' => $user->id,
            'role' => $role,
            'accepted_at' => now(),
        ]);

        AuditLog::record('sso.member_provisioned', $team, [
            'user_id' => $user->id,
            'role' => $role,
        ], $user);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function extractEmail(array $claims): ?string
    {
        foreach (['email', 'preferred_username', 'upn'] as $key) {
            $v = $claims[$key] ?? null;
            if (is_string($v) && str_contains($v, '@')) {
                return strtolower(trim($v));
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function emailVerified(array $claims): bool
    {
        if (array_key_exists('email_verified', $claims)) {
            return $claims['email_verified'] === true || $claims['email_verified'] === 'true' || $claims['email_verified'] === 1;
        }

        // Entra often omits email_verified when email is present from a trusted tenant.
        return isset($claims['email']) || isset($claims['upn']);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function displayName(array $claims, string $email): string
    {
        foreach (['name', 'given_name'] as $key) {
            $v = $claims[$key] ?? null;
            if (is_string($v) && trim($v) !== '') {
                return trim($v);
            }
        }

        return Str::title(str_replace(['.', '_', '-'], ' ', Str::before($email, '@')));
    }
}
