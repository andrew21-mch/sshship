<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class SupportTicketAttachment extends Model
{
    protected $fillable = [
        'support_ticket_message_id',
        'original_filename',
        'disk',
        'path',
        'size_bytes',
        'mime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (SupportTicketAttachment $attachment): void {
            if ($attachment->path !== '' && $attachment->disk !== '') {
                try {
                    Storage::disk($attachment->disk)->delete($attachment->path);
                } catch (\Throwable) {
                }
            }
        });
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportTicketMessage::class, 'support_ticket_message_id');
    }

    public function humanSize(): string
    {
        $b = (int) ($this->size_bytes ?? 0);
        if ($b < 1024) {
            return $b.' B';
        }
        if ($b < 1024 * 1024) {
            return round($b / 1024, 1).' KB';
        }

        return round($b / 1024 / 1024, 1).' MB';
    }
}
