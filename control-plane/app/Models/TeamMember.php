<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamMember extends Model
{
    public const ROLE_OWNER     = 'owner';
    public const ROLE_ADMIN     = 'admin';
    public const ROLE_DEVELOPER = 'developer';
    public const ROLE_VIEWER    = 'viewer';

    public const ROLES = [self::ROLE_OWNER, self::ROLE_ADMIN, self::ROLE_DEVELOPER, self::ROLE_VIEWER];

    protected $fillable = [
        'team_id', 'user_id', 'role',
        'invite_token', 'invite_email', 'invite_expires_at', 'accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
            'invite_expires_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null;
    }

    public function canDeploy(): bool
    {
        return in_array($this->role, [self::ROLE_OWNER, self::ROLE_ADMIN, self::ROLE_DEVELOPER]);
    }

    public function canManage(): bool
    {
        return in_array($this->role, [self::ROLE_OWNER, self::ROLE_ADMIN]);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
