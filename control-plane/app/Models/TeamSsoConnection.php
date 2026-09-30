<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeamSsoConnection extends Model
{
    public const PROVIDER_OIDC = 'oidc';

    public const PROVIDER_OKTA = 'okta';

    public const PROVIDER_ENTRA = 'entra';

    public const PROVIDER_GOOGLE_WORKSPACE = 'google_workspace';

    /** @var list<string> */
    public const PROVIDERS = [
        self::PROVIDER_OIDC,
        self::PROVIDER_OKTA,
        self::PROVIDER_ENTRA,
        self::PROVIDER_GOOGLE_WORKSPACE,
    ];

    protected $fillable = [
        'team_id',
        'name',
        'provider',
        'issuer',
        'client_id',
        'client_secret',
        'allowed_email_domains',
        'enabled',
        'enforce_sso',
        'enforce_2fa',
        'jit_provisioning',
        'default_role',
        'scopes',
        'last_tested_at',
    ];

    protected $hidden = [
        'client_secret',
    ];

    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'allowed_email_domains' => 'array',
            'scopes' => 'array',
            'enabled' => 'boolean',
            'enforce_sso' => 'boolean',
            'enforce_2fa' => 'boolean',
            'jit_provisioning' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function identities(): HasMany
    {
        return $this->hasMany(TeamSsoIdentity::class);
    }

    /**
     * @return list<string>
     */
    public function normalizedDomains(): array
    {
        $domains = is_array($this->allowed_email_domains) ? $this->allowed_email_domains : [];

        return array_values(array_unique(array_filter(array_map(
            static fn ($d) => strtolower(trim((string) $d)),
            $domains
        ))));
    }

    public function emailAllowed(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '' || ! str_contains($email, '@')) {
            return false;
        }
        $domain = substr($email, strrpos($email, '@') + 1);
        $allowed = $this->normalizedDomains();

        return $allowed !== [] && in_array($domain, $allowed, true);
    }

    /**
     * @return list<string>
     */
    public function oidcScopes(): array
    {
        $scopes = is_array($this->scopes) ? $this->scopes : [];
        if ($scopes === []) {
            return ['openid', 'profile', 'email'];
        }

        if (! in_array('openid', $scopes, true)) {
            array_unshift($scopes, 'openid');
        }

        return array_values(array_unique($scopes));
    }

    public function discoveryUrl(): string
    {
        return rtrim($this->issuer, '/').'/.well-known/openid-configuration';
    }
}
