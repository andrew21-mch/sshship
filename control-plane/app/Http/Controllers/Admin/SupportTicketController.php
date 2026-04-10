<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InAppNotification;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Services\SupportTicketAttachmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportTicketController extends Controller
{
    public function __construct(
        private readonly SupportTicketAttachmentService $attachments,
    ) {}

    public function index(Request $request)
    {
        $query = SupportTicket::query()->with('user')->latest('updated_at');

        $filter = $request->input('status');
        if ($filter === 'open') {
            $query->where('status', SupportTicket::STATUS_OPEN);
        } elseif ($filter === 'closed') {
            $query->where('status', SupportTicket::STATUS_CLOSED);
        }

        $tickets = $query->paginate(30)->withQueryString();

        return view('admin.support-tickets.index', [
            'title' => 'Support tickets',
            'tickets' => $tickets,
            'filter' => $filter,
        ]);
    }

    public function show(SupportTicket $supportTicket)
    {
        $supportTicket->load([
            'user',
            'messages' => fn ($q) => $q->with(['user', 'attachments'])->orderBy('id'),
        ]);

        return view('admin.support-tickets.show', [
            'title' => 'Ticket #'.$supportTicket->id,
            'ticket' => $supportTicket,
        ]);
    }

    public function reply(Request $request, SupportTicket $supportTicket)
    {
        abort_unless($supportTicket->isOpen(), 403);

        $data = $request->validate(array_merge([
            'body' => ['nullable', 'string', 'max:50000'],
        ], SupportTicketAttachmentService::attachmentRules()));

        $files = array_values(array_filter($request->file('attachments', [])));
        $this->attachments->assertValidExtensions($files);

        $body = trim($data['body'] ?? '');
        if ($body === '' && $files === []) {
            throw ValidationException::withMessages([
                'body' => 'Add a message or at least one attachment.',
            ]);
        }

        /** @var User $admin */
        $admin = $request->user();

        $message = SupportTicketMessage::create([
            'support_ticket_id' => $supportTicket->id,
            'user_id' => $admin->id,
            'body' => $body,
            'is_staff' => true,
        ]);

        $this->attachments->storeUploadedFiles($message, $files);

        $link = url('/support/'.$supportTicket->id);
        InAppNotification::notify(
            $supportTicket->user_id,
            'support.reply',
            'Reply on ticket #'.$supportTicket->id,
            'The support team replied to: '.$supportTicket->subject,
            $link
        );

        $this->maybeEmailUserReply($supportTicket->user, $supportTicket, $body, count($files));

        return back()->with('status', 'Reply sent.');
    }

    public function downloadAttachment(SupportTicket $supportTicket, SupportTicketAttachment $attachment): StreamedResponse
    {
        $attachment->load('message');
        abort_if(! $attachment->message || (int) $attachment->message->support_ticket_id !== (int) $supportTicket->id, 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_filename);
    }

    public function close(SupportTicket $supportTicket)
    {
        $supportTicket->update(['status' => SupportTicket::STATUS_CLOSED]);

        return back()->with('status', 'Ticket closed.');
    }

    public function reopen(SupportTicket $supportTicket)
    {
        $supportTicket->update(['status' => SupportTicket::STATUS_OPEN]);

        return back()->with('status', 'Ticket reopened.');
    }

    private function maybeEmailUserReply(?User $user, SupportTicket $ticket, string $body, int $attachmentCount): void
    {
        if (! $user || ! is_string($user->email) || $user->email === '') {
            return;
        }

        $bodyBlock = $body !== ''
            ? $body
            : ($attachmentCount > 0 ? '(See attachments in the support thread.)' : '');

        $text = "We replied to your ticket #{$ticket->id} ({$ticket->subject}):\n\n"
            .$bodyBlock
            .($attachmentCount > 0 ? "\n\n{$attachmentCount} attachment(s) — open the thread to download.\n" : '')
            ."\nView the thread: ".url('/support/'.$ticket->id)."\n";

        try {
            Mail::raw($text, function ($message) use ($user, $ticket): void {
                $message->to($user->email)->subject("[sshship] Reply: {$ticket->subject}");
            });
        } catch (\Throwable) {
        }
    }
}
