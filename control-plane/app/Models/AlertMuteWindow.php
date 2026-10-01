<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertMuteWindow extends Model
{
    public const SCOPE_ALL = 'all';

    public const SCOPE_UPTIME = 'uptime';

    public const SCOPE_INFRA = 'infra';

    public const SCOPE_PROJECT_HEALTH = 'project_health';

    protected $fillable = [
        'team_id',
        'user_id',
        'scope',
        'reason',
        'starts_at',
        'ends_at',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function covers(string $sourceType): bool
    {
        $scope = $this->scope ?: self::SCOPE_ALL;
        if ($scope === self::SCOPE_ALL) {
            return true;
        }

        return match ($sourceType) {
            'uptime', OnCallEscalation::SOURCE_UPTIME => $scope === self::SCOPE_UPTIME,
            'server_unreachable', OnCallEscalation::SOURCE_SERVER_UNREACHABLE, 'infra' => $scope === self::SCOPE_INFRA,
            'project_health', OnCallEscalation::SOURCE_PROJECT_HEALTH => $scope === self::SCOPE_PROJECT_HEALTH,
            default => $scope === self::SCOPE_ALL,
        };
    }
}
