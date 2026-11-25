<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerDomain extends Model
{
    protected $fillable = [
        'server_id', 'project_id', 'hostname', 'nginx_file', 'listens_https', 'has_certificate',
        'certificate_matches', 'certificate_expires_at', 'certificate_issuer', 'certificate_path',
        'managed_by_certbot', 'ssl_status', 'ssl_error', 'ssl_log', 'ssl_steps', 'ssl_started_at', 'verified_public', 'scanned_at',
    ];

    protected $casts = [
        'listens_https' => 'boolean',
        'has_certificate' => 'boolean',
        'certificate_matches' => 'boolean',
        'managed_by_certbot' => 'boolean',
        'verified_public' => 'boolean',
        'ssl_steps' => 'array',
        'certificate_expires_at' => 'datetime',
        'ssl_started_at' => 'datetime',
        'scanned_at' => 'datetime',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** HTTPS works for this hostname: a matching, unexpired certificate is served on 443. */
    public function httpsActive(): bool
    {
        return $this->has_certificate && $this->certificate_matches
            && $this->certificate_expires_at !== null && $this->certificate_expires_at->isFuture();
    }

    public function daysLeft(): ?int
    {
        return $this->certificate_expires_at ? (int) now()->diffInDays($this->certificate_expires_at, false) : null;
    }

    /** active | expiring | expired | mismatch | http | issuing | failed */
    public function state(): string
    {
        return match (true) {
            $this->ssl_status === 'issuing' => 'issuing',
            $this->ssl_status === 'failed' && ! $this->httpsActive() => 'failed',
            $this->has_certificate && ! $this->certificate_matches => 'mismatch',
            $this->has_certificate && $this->certificate_expires_at?->isPast() => 'expired',
            $this->httpsActive() && ($this->daysLeft() ?? 99) < 14 => 'expiring',
            $this->httpsActive() => 'active',
            default => 'http',
        };
    }
}
