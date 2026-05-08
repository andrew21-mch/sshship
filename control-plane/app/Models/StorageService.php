<?php

namespace App\Models;

use App\Casts\SecretsEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorageService extends Model
{
    public const STATUS_PENDING      = 'pending';
    public const STATUS_PROVISIONING = 'provisioning';
    public const STATUS_ACTIVE       = 'active';
    public const STATUS_ERROR        = 'error';

    protected $fillable = [
        'user_id', 'team_id', 'server_id',
        'name', 'status',
        'port', 'console_port', 'data_path',
        'access_key', 'secret_key',
        'endpoint_url', 'provision_output', 'provisioned_at',
    ];

    protected $hidden = ['access_key', 'secret_key'];

    protected function casts(): array
    {
        return [
            'port'           => 'integer',
            'console_port'   => 'integer',
            'access_key'     => SecretsEncrypted::class,
            'secret_key'     => SecretsEncrypted::class,
            'provisioned_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function buckets(): HasMany
    {
        return $this->hasMany(StorageBucket::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE       => 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400',
            self::STATUS_PROVISIONING => 'bg-amber-500/10 border-amber-500/30 text-amber-400',
            self::STATUS_ERROR        => 'bg-red-500/10 border-red-500/30 text-red-400',
            default                   => 'bg-slate-800 border-slate-700 text-slate-400',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE       => 'Active',
            self::STATUS_PROVISIONING => 'Provisioning…',
            self::STATUS_ERROR        => 'Error',
            default                   => 'Pending',
        };
    }
}
