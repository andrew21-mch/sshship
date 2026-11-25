<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerCertificate extends Model
{
    protected $fillable = ['server_id', 'name', 'domains', 'expires_at', 'in_use', 'used_by', 'scanned_at'];

    protected $casts = [
        'domains' => 'array',
        'used_by' => 'array',
        'in_use' => 'boolean',
        'expires_at' => 'datetime',
        'scanned_at' => 'datetime',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function expired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** certbot cert names are hostnames, optionally with a -0001 style suffix. */
    public static function validName(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,250}$/', $name);
    }
}
