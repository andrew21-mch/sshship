<?php

namespace App\Models;

use App\Casts\SecretsEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GithubRunner extends Model
{
    public const STATUS_PENDING      = 'pending';
    public const STATUS_PROVISIONING = 'provisioning';
    public const STATUS_ACTIVE       = 'active';
    public const STATUS_ERROR        = 'error';
    public const STATUS_REMOVING     = 'removing';

    public const SCOPE_REPO = 'repo';
    public const SCOPE_ORG  = 'org';

    protected $fillable = [
        'user_id', 'team_id', 'server_id',
        'name', 'status',
        'scope', 'github_url', 'owner', 'repo', 'org',
        'runner_name', 'labels', 'install_path',
        'github_pat', 'github_runner_id',
        'provision_output', 'provisioned_at',
    ];

    protected $hidden = ['github_pat'];

    protected function casts(): array
    {
        return [
            'labels'           => 'array',
            'github_pat'       => SecretsEncrypted::class,
            'github_runner_id' => 'integer',
            'provisioned_at'   => 'datetime',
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

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE       => 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400',
            self::STATUS_PROVISIONING,
            self::STATUS_REMOVING     => 'bg-amber-500/10 border-amber-500/30 text-amber-400',
            self::STATUS_ERROR        => 'bg-red-500/10 border-red-500/30 text-red-400',
            default                   => 'bg-slate-800 border-slate-700 text-slate-400',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE       => 'Active',
            self::STATUS_PROVISIONING => 'Provisioning…',
            self::STATUS_REMOVING     => 'Removing…',
            self::STATUS_ERROR        => 'Error',
            default                   => 'Pending',
        };
    }

    /**
     * @return list<string>
     */
    public function labelList(): array
    {
        $labels = $this->labels;
        if (! is_array($labels)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($l) => is_string($l) ? trim($l) : '',
            $labels
        )));
    }

    public function labelsCsv(): string
    {
        return implode(',', $this->labelList());
    }

    public function registrationApiPath(): string
    {
        if ($this->scope === self::SCOPE_ORG) {
            return '/orgs/'.rawurlencode((string) $this->org).'/actions/runners/registration-token';
        }

        return '/repos/'.rawurlencode((string) $this->owner).'/'.rawurlencode((string) $this->repo).'/actions/runners/registration-token';
    }

    public function removeTokenApiPath(): string
    {
        if ($this->scope === self::SCOPE_ORG) {
            return '/orgs/'.rawurlencode((string) $this->org).'/actions/runners/remove-token';
        }

        return '/repos/'.rawurlencode((string) $this->owner).'/'.rawurlencode((string) $this->repo).'/actions/runners/remove-token';
    }

    public function runnersListApiPath(): string
    {
        if ($this->scope === self::SCOPE_ORG) {
            return '/orgs/'.rawurlencode((string) $this->org).'/actions/runners';
        }

        return '/repos/'.rawurlencode((string) $this->owner).'/'.rawurlencode((string) $this->repo).'/actions/runners';
    }

    /**
     * Example workflow YAML for primary self-hosted runs-on.
     */
    public function primaryWorkflowSnippet(): string
    {
        $labels = json_encode($this->labelList() ?: ['self-hosted', 'linux', 'sshship'], JSON_UNESCAPED_SLASHES);

        return "jobs:\n  build:\n    runs-on: {$labels}\n    steps:\n      - uses: actions/checkout@v4";
    }

    /**
     * Example workflow YAML that toggles self-hosted via a repo variable.
     * Built in PHP so Blade never sees GitHub's ${{ }} expression syntax.
     */
    public function backupWorkflowSnippet(): string
    {
        $labels = json_encode($this->labelList() ?: ['self-hosted', 'linux', 'sshship'], JSON_UNESCAPED_SLASHES);
        $expr = '${{ vars.USE_SSHSHIP_RUNNER == \'true\' && fromJSON(\''.$labels.'\') || \'ubuntu-latest\' }}';

        return "jobs:\n  build:\n    runs-on: {$expr}\n    steps:\n      - uses: actions/checkout@v4";
    }
}
