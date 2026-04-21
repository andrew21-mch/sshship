<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\SupportTicket;
use Illuminate\Support\Facades\DB;

class SupportTicketMessage extends Model
{
    protected $fillable = [
        'support_ticket_id',
        'user_id',
        'body',
        'is_staff',
        'is_internal',
    ];

    protected function casts(): array
    {
        return [
            'is_staff' => 'boolean',
            'is_internal' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (SupportTicketMessage $message): void {
            $ticketId = (int) $message->support_ticket_id;
            if ($ticketId <= 0) {
                return;
            }

            // Keep ticket timestamps + triage fields current for admin workflows.
            // Use a direct update to avoid model event recursion.
            SupportTicket::query()
                ->whereKey($ticketId)
                ->update([
                    'updated_at' => now(),
                    'last_message_is_staff' => (bool) $message->is_staff,
                    'last_message_at' => now(),
                    'last_staff_message_at' => $message->is_staff ? now() : DB::raw('last_staff_message_at'),
                ]);
        });
    }

    public function supportTicket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupportTicketAttachment::class, 'support_ticket_message_id')->orderBy('id');
    }
}
