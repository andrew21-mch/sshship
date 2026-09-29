<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ObservatoryDashboard extends Model
{
    public const KIND_OVERVIEW = 'overview';

    public const KIND_SERVER = 'server';

    public const KIND_COMPARE = 'compare';

    /** @var list<string> */
    public const KINDS = [
        self::KIND_OVERVIEW,
        self::KIND_SERVER,
        self::KIND_COMPARE,
    ];

    protected $fillable = [
        'user_id',
        'name',
        'kind',
        'config',
        'pinned',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'pinned' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'kind' => $this->kind,
            'config' => is_array($this->config) ? $this->config : [],
            'pinned' => (bool) $this->pinned,
            'builtin' => false,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
