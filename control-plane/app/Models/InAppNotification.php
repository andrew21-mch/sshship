<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InAppNotification extends Model
{
    protected $table = 'in_app_notifications';

    protected $fillable = ['user_id', 'type', 'title', 'body', 'link', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    /** Create and persist a notification for a user */
    public static function notify(int $userId, string $type, string $title, ?string $body = null, ?string $link = null): self
    {
        return self::create(['user_id' => $userId, 'type' => $type, 'title' => $title, 'body' => $body, 'link' => $link]);
    }

    /** Icon class per type */
    public function iconClass(): string
    {
        return match ($this->type) {
            'deploy.success' => 'text-emerald-400',
            'deploy.failed'  => 'text-red-400',
            'critical'       => 'text-red-400',
            'alert'          => 'text-amber-400',
            'support.reply'  => 'text-sky-400',
            default          => 'text-slate-400',
        };
    }
}
