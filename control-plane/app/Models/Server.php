<?php

namespace App\Models;

use App\Casts\SecretsEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Server extends Model
{
    protected $fillable = [
        'user_id', 'team_id',
        'name', 'host', 'port', 'ssh_user', 'ssh_private_key', 'ssh_known_hosts',
        'maintenance_until',
    ];

    /** @var list<string> */
    protected $hidden = [
        'ssh_private_key',
    ];

    protected function casts(): array
    {
        return [
            'port'            => 'integer',
            'ssh_private_key' => SecretsEncrypted::class,
            'maintenance_until' => 'datetime',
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

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(ServerMetric::class)->orderByDesc('recorded_at');
    }

    public function latestMetric(): HasOne
    {
        return $this->hasOne(ServerMetric::class)->latestOfMany('recorded_at');
    }

    public function alertRules(): HasMany
    {
        return $this->hasMany(ServerAlertRule::class);
    }

    public function logAlertRules(): HasMany
    {
        return $this->hasMany(LogAlertRule::class);
    }

    /**
     * Fields for executor SSH endpoints (/deploy, /exec, /ssh-test) and terminal exchange.
     *
     * @return array{host: string, port: int, ssh_user: string, ssh_private_key: string, ssh_known_hosts?: string}
     */
    public function executorSshPayload(): array
    {
        $p = [
            'host'            => $this->host,
            'port'            => $this->port,
            'ssh_user'        => $this->ssh_user,
            'ssh_private_key' => $this->ssh_private_key,
        ];
        $kh = $this->ssh_known_hosts;
        if (is_string($kh) && trim($kh) !== '') {
            $p['ssh_known_hosts'] = trim($kh);
        }

        return $p;
    }
}
