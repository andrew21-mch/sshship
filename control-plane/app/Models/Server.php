<?php

namespace App\Models;

use App\Casts\SecretsEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Relations\LatestServerMetric;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Server extends Model
{
    protected $fillable = [
        'user_id', 'team_id',
        'server_group_id',
        'public_id',
        'name', 'provider', 'provider_source', 'host', 'port', 'ssh_user', 'ssh_private_key', 'ssh_known_hosts',
        'maintenance_until',
        'infra_health_ignore',
        'metrics_fail_streak',
        'unreachable_notified_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'ssh_private_key',
        'ssh_known_hosts',
        'sudo_password',
    ];

    protected function casts(): array
    {
        return [
            'port'            => 'integer',
            'ssh_private_key' => SecretsEncrypted::class,
            'sudo_password'   => SecretsEncrypted::class,
            'maintenance_until' => 'datetime',
            'infra_health_ignore' => 'array',
            'metrics_fail_streak' => 'integer',
            'unreachable_notified_at' => 'datetime',
            'domains_scanned_at' => 'datetime',
            'certificates_listed' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $server): void {
            $server->ensurePublicId();
        });

        static::retrieved(function (self $server): void {
            // Only backfill when the column was actually selected and is empty.
            // Partial selects (e.g. select('id')) don't load public_id at all;
            // treating that as "missing" used to mint and persist a new ULID,
            // rotating the server's public URL and 404ing every old link.
            if (! array_key_exists('public_id', $server->getAttributes()) || $server->hasPublicId()) {
                return;
            }

            $server->ensurePublicId();

            // Guard on whereNull so a stale model can never overwrite an existing id.
            $updated = static::query()
                ->whereKey($server->getKey())
                ->where(fn ($q) => $q->whereNull('public_id')->orWhere('public_id', ''))
                ->update(['public_id' => $server->public_id]);

            if ($updated === 0) {
                $server->public_id = static::query()->whereKey($server->getKey())->value('public_id');
            }

            $server->syncOriginalAttribute('public_id');
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function getRouteKey(): mixed
    {
        if ($this->hasPublicId()) {
            return $this->public_id;
        }

        return $this->getKey();
    }

    public function hasPublicId(): bool
    {
        return is_string($this->public_id) && trim($this->public_id) !== '';
    }

    public function ensurePublicId(): void
    {
        if (! $this->hasPublicId()) {
            $this->public_id = (string) Str::ulid();
        }
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $field ??= $this->getRouteKeyName();

        $model = $this->newQuery()
            ->where($field, $value)
            ->first();

        if ($model !== null || $field !== $this->getRouteKeyName() || ! ctype_digit((string) $value)) {
            return $model;
        }

        return $this->newQuery()->whereKey($value)->first();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ServerGroup::class, 'server_group_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(ServerCertificate::class)->orderBy('name');
    }

    public function domains(): HasMany
    {
        return $this->hasMany(ServerDomain::class)->orderBy('hostname');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function databaseBackups(): HasMany
    {
        return $this->hasMany(DatabaseBackup::class);
    }

    public function githubRunners(): HasMany
    {
        return $this->hasMany(GithubRunner::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(ServerMetric::class)->orderByDesc('recorded_at');
    }

    public function latestMetric(): HasOne
    {
        return new LatestServerMetric(
            ServerMetric::query()->orderByDesc('recorded_at')->orderByDesc('id'),
            $this,
            'server_id',
            'id',
        );
    }

    public function alertRules(): HasMany
    {
        return $this->hasMany(ServerAlertRule::class);
    }

    public function logAlertRules(): HasMany
    {
        return $this->hasMany(LogAlertRule::class);
    }

    public function systemdWatches(): HasMany
    {
        return $this->hasMany(ServerSystemdWatch::class);
    }

    public function filesystemDailies(): HasMany
    {
        return $this->hasMany(ServerFilesystemDaily::class);
    }

    /**
     * Trust on first use: store the host key the executor saw on our first successful connection.
     * Every later SSH connection is then verified against it (protects against MITM / IP takeover).
     */
    public function pinObservedHostKey(mixed $line): bool
    {
        if (! is_string($line) || ($line = trim($line)) === '' || filled($this->ssh_known_hosts)) {
            return false;
        }
        // Expect "host keytype base64key" — reject anything that isn't a single known_hosts line.
        if (str_contains($line, "\n") || ! preg_match('/^\S+ (ssh-|ecdsa-|sk-)\S+ [A-Za-z0-9+\/=]+$/', $line)) {
            return false;
        }

        $this->forceFill(['ssh_known_hosts' => $line])->saveQuietly();

        return true;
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

    /**
     * Docker container names to skip for infra health alerts (exact match).
     *
     * @return list<string>
     */
    public function infraIgnoreDockerNames(): array
    {
        $raw = $this->infra_health_ignore ?? [];
        if (! is_array($raw)) {
            return [];
        }
        $list = $raw['docker'] ?? [];
        if (! is_array($list)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(static fn ($v) => is_string($v) ? trim($v) : '', $list))));
    }

    /**
     * systemd unit names (with .service suffix) to skip for failed-unit alerts.
     *
     * @return list<string>
     */
    public function infraIgnoreSystemdUnits(): array
    {
        $raw = $this->infra_health_ignore ?? [];
        if (! is_array($raw)) {
            return [];
        }
        $list = $raw['systemd'] ?? [];
        if (! is_array($list)) {
            return [];
        }
        $out = [];
        foreach ($list as $v) {
            if (! is_string($v)) {
                continue;
            }
            $t = trim($v);
            if ($t === '') {
                continue;
            }
            $t = str_ends_with($t, '.service') ? $t : $t.'.service';
            $out[] = $t;
        }

        return array_values(array_unique($out));
    }

    /**
     * True when metrics collection has already failed several times in a row.
     * Live Docker/PM2/systemd SSH on the server page should skip in this case.
     */
    public function isLikelyUnreachable(): bool
    {
        return (int) $this->metrics_fail_streak >= 3;
    }
}
