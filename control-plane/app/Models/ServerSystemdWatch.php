<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerSystemdWatch extends Model
{
    protected $fillable = [
        'server_id',
        'unit',
        'enabled',
        'is_down',
        'last_state',
        'last_alerted_at',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'is_down' => 'boolean',
            'last_alerted_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * Normalize a unit name to end with .service when no unit type suffix is present.
     */
    public static function normalizeUnit(string $unit): string
    {
        $unit = trim($unit);
        $unit = preg_replace('/\s+/', '', $unit) ?? $unit;
        if ($unit === '') {
            return '';
        }

        // Already has a known unit type suffix
        if (preg_match('/\.(service|socket|timer|target|path|mount|scope|slice|device|swap|automount)$/i', $unit)) {
            return strtolower($unit);
        }

        return strtolower($unit).'.service';
    }
}
