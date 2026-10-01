<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnCallRotationMember extends Model
{
    protected $fillable = [
        'on_call_rotation_id',
        'user_id',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function rotation(): BelongsTo
    {
        return $this->belongsTo(OnCallRotation::class, 'on_call_rotation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
