<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'team_id', 'event',
        'auditable_type', 'auditable_id',
        'meta', 'ip', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'meta'       => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return array{0: ?int, 1: ?int} [userId, teamId] for visibility / attribution when auth is missing
     */
    public static function inferActorContext(?Model $subject): array
    {
        if ($subject === null) {
            return [auth()->id(), auth()->user()?->current_team_id];
        }

        if ($subject instanceof Deployment) {
            $subject->loadMissing('project');
            $p = $subject->project;

            return [$p?->user_id, $p?->team_id];
        }

        if ($subject instanceof Server) {
            return [$subject->user_id, $subject->team_id];
        }

        if ($subject instanceof Project) {
            return [$subject->user_id, $subject->team_id];
        }

        if ($subject instanceof ProjectEnvironment) {
            $subject->loadMissing('project');
            $p = $subject->project;

            return [$p?->user_id, $p?->team_id];
        }

        if ($subject instanceof ProjectEnvVar) {
            $subject->loadMissing('project');
            $p = $subject->project;

            return [$p?->user_id, $p?->team_id];
        }

        if ($subject instanceof CronJob) {
            $subject->loadMissing('project');
            $p = $subject->project;

            return [$p?->user_id, $p?->team_id];
        }

        if ($subject instanceof DatabaseBackup) {
            $subject->loadMissing('project', 'server');
            $p = $subject->project;
            $s = $subject->server ?? $p?->server;

            return [$s?->user_id ?? $p?->user_id, $s?->team_id ?? $p?->team_id];
        }

        if ($subject instanceof StorageService) {
            return [$subject->user_id, $subject->team_id];
        }

        if ($subject instanceof GithubRunner) {
            return [$subject->user_id, $subject->team_id];
        }

        if ($subject instanceof ServerAlertRule) {
            $subject->loadMissing('server');
            $s = $subject->server;

            return [$s?->user_id, $s?->team_id];
        }

        if ($subject instanceof Team) {
            return [$subject->owner_id, $subject->id];
        }

        if ($subject instanceof TeamMember) {
            return [auth()->id(), $subject->team_id];
        }

        if ($subject instanceof User) {
            return [$subject->id, $subject->current_team_id];
        }

        return [auth()->id(), auth()->user()?->current_team_id];
    }

    public static function record(
        string $event,
        ?Model $subject = null,
        array $meta = [],
        ?User $user = null,
    ): self {
        $userId = $user?->id ?? auth()->id();
        $teamId = auth()->user()?->current_team_id;

        [$ctxUserId, $ctxTeamId] = self::inferActorContext($subject);

        if ($userId === null) {
            $userId = $ctxUserId;
        }
        if ($teamId === null) {
            $teamId = $ctxTeamId;
        }

        if ($teamId !== null && (! is_numeric($teamId) || (int) $teamId <= 0)) {
            $teamId = null;
        } else {
            $teamId = $teamId !== null ? (int) $teamId : null;
        }

        $payload = [
            'user_id'        => $userId,
            'team_id'        => $teamId,
            'event'          => $event,
            'auditable_type' => $subject ? $subject::class : null,
            'auditable_id'   => $subject?->getKey(),
            'meta'           => $meta !== [] ? $meta : null,
            'ip'             => request()?->ip(),
            'created_at'     => now(),
        ];

        try {
            return self::create($payload);
        } catch (\Illuminate\Database\QueryException $e) {
            // Stale current_team_id (or similar FK) must not break auth / token issuance.
            if ($payload['team_id'] !== null) {
                $payload['team_id'] = null;

                return self::create($payload);
            }

            throw $e;
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
