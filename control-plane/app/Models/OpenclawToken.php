<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpenclawToken extends Model
{
    protected $fillable = [
        'name',
        'token_hash',
        'abilities',
        'user_id',
        'team_id',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'datetime',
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

    public function can(string $ability): bool
    {
        $abilities = $this->abilities ?? [];
        if (! is_array($abilities)) {
            return false;
        }

        return in_array($ability, $abilities, true) || in_array('*', $abilities, true);
    }
}

