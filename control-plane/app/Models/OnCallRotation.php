<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OnCallRotation extends Model
{
    protected $fillable = [
        'team_id',
        'name',
        'enabled',
        'timezone',
        'handoff_weekday',
        'handoff_time',
        'rotation_days',
        'anchor_at',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'handoff_weekday' => 'integer',
            'rotation_days' => 'integer',
            'anchor_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(OnCallRotationMember::class)->orderBy('position');
    }
}
