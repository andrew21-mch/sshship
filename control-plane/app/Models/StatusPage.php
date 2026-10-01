<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StatusPage extends Model
{
    protected $fillable = [
        'user_id',
        'team_id',
        'name',
        'slug',
        'is_public',
        'access_token',
        'password_hash',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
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

    public function items(): HasMany
    {
        return $this->hasMany(StatusPageItem::class)->orderBy('sort_order');
    }

    public function subscribers(): HasMany
    {
        return $this->hasMany(StatusPageSubscriber::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(StatusPageMaintenance::class)->orderByDesc('starts_at');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(StatusPageIncident::class)->orderByDesc('id');
    }
}
