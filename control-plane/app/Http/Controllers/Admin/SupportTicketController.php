<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InAppNotification;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportCannedReply;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Services\SupportTicketAttachmentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
        $query = SupportTicket::query()
            ->with(['user', 'assignedTo'])
            ->latest('updated_at');

        $filter = $request->input('status');
        if ($filter === 'open') {
            $query->where('status', SupportTicket::STATUS_OPEN);
        } elseif ($filter === 'closed') {
            $query->where('status', SupportTicket::STATUS_CLOSED);
        }

        $q = trim((string) $request->input('q', ''));
        if ($q !== '') {
            $ql = mb_strtolower($q);
            $query->where(function ($qq) use ($q, $ql) {
                if (ctype_digit($q)) {
                    $qq->orWhere('id', (int) $q);
                }
                $qq->orWhereRaw('LOWER(subject) LIKE ?', ['%'.$ql.'%'])
                    ->orWhereHas('user', fn ($u) => $u->whereRaw('LOWER(email) LIKE ?', ['%'.$ql.'%']));
            });
        }

        $priority = (string) $request->input('priority', '');
        if ($priority !== '') {
            $query->where('priority', $priority);
        }

        $needsReply = $request->boolean('needs_reply');
        if ($needsReply) {
            $query->where('status', SupportTicket::STATUS_OPEN)->where('last_message_is_staff', false);
        }

        $assignee = (int) $request->input('assignee', 0);
        if ($assignee > 0) {
            $query->where('assigned_to_user_id', $assignee);
        } elseif ($request->input('assignee') === 'unassigned') {
            $query->whereNull('assigned_to_user_id');
        }

        $tickets = $query->paginate(30)->withQueryString();

        return view('admin.support-tickets.index', [
            'title' => 'Support tickets',
            'tickets' => $tickets,
            'filter' => $filter,
            'q' => $q,
            'priority' => $priority,
            'needsReply' => $needsReply,
            'assignee' => $request->input('assignee'),
            'admins' => User::query()->where('is_admin', true)->orderBy('email')->get(['id', 'email']),
        ]);
    }

    public function show(SupportTicket $supportTicket)
    {
        $supportTicket->load([
            'user',
            'assignedTo',
            'messages' => fn ($q) => $q->with(['user', 'attachments'])->orderBy('id'),
        ]);

        return view('admin.support-tickets.show', [
            'title' => 'Ticket #'.$supportTicket->id,
            'ticket' => $supportTicket,
            'admins' => User::query()->where('is_admin', true)->orderBy('email')->get(['id', 'email']),
            'canned' => SupportCannedReply::query()->orderBy('title')->get(['id', 'title', 'body']),
        ]);
    }

    public function reply(Request $request, SupportTicket $supportTicket)
    {
        abort_unless($supportTicket->isOpen(), 403);

        $data = $request->validate(array_merge([
            'body' => ['nullable', 'string', 'max:50000'],
            'internal' => ['nullable', 'boolean'],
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

        $internal = (bool) ($data['internal'] ?? false);

        $message = SupportTicketMessage::create([
            'support_ticket_id' => $supportTicket->id,
            'user_id' => $admin->id,
            'body' => $body,
            'is_staff' => true,
            'is_internal' => $internal,
        ]);

        $this->attachments->storeUploadedFiles($message, $files);

        if (! $internal) {
            $link = url('/support/'.$supportTicket->id);
            InAppNotification::notify(
                $supportTicket->user_id,
                'support.reply',
                'Reply on ticket #'.$supportTicket->id,
                'The support team replied to: '.$supportTicket->subject,
                $link
            );

            $this->maybeEmailUserReply($supportTicket->user, $supportTicket, $body, count($files));
        }

        return back()->with('status', $internal ? 'Internal note added.' : 'Reply sent.');
    }

    public function updateMeta(Request $request, SupportTicket $supportTicket)
    {
        $data = $request->validate([
            'priority' => ['required', Rule::in(SupportTicket::PRIORITIES)],
            'assigned_to_user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('is_admin', true)),
            ],
        ]);

        $supportTicket->update([
            'priority' => $data['priority'],
            'assigned_to_user_id' => $data['assigned_to_user_id'] ?: null,
        ]);

        return back()->with('status', 'Ticket updated.');
    }

    public function downloadAttachment(SupportTicket $supportTicket, SupportTicketAttachment $attachment): StreamedResponse
    {
        $attachment->load('message');
        abort_if(! $attachment->message || (int) $attachment->message->support_ticket_id !== (int) $supportTicket->id, 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_filename);
    }

    public function close(SupportTicket $supportTicket)
    {
        $supportTicket->update(['status' => SupportTicket::STATUS_CLOSED, 'closed_at' => now()]);

        return back()->with('status', 'Ticket closed.');
    }

    public function reopen(SupportTicket $supportTicket)
    {
        $supportTicket->update(['status' => SupportTicket::STATUS_OPEN, 'closed_at' => null]);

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
