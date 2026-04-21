<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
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
        $tickets = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->latest('updated_at')
            ->paginate(15);

        return view('support.index', [
            'title' => 'Support',
            'tickets' => $tickets,
        ]);
    }

    public function create()
    {
        return view('support.create', [
            'title' => 'New ticket',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(array_merge([
            'subject' => ['required', 'string', 'max:255'],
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

        $ticket = SupportTicket::create([
            'user_id' => $request->user()->id,
            'subject' => $data['subject'],
            'status' => SupportTicket::STATUS_OPEN,
            'priority' => SupportTicket::PRIORITY_NORMAL,
            'last_message_is_staff' => false,
            'last_message_at' => now(),
        ]);

        $message = SupportTicketMessage::create([
            'support_ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'body' => $body,
            'is_staff' => false,
            'is_internal' => false,
        ]);

        $this->attachments->storeUploadedFiles($message, $files);

        $this->notifySupportTeamNewTicket($ticket, $request->user()->email, count($files));

        return redirect()
            ->route('support.show', $ticket)
            ->with('status', 'Ticket opened. We will reply here and by email when applicable.');
    }

    public function show(Request $request, SupportTicket $ticket)
    {
        abort_if($ticket->user_id !== $request->user()->id, 404);

        $ticket->load([
            'messages' => fn ($q) => $q->where('is_internal', false)->with(['user', 'attachments'])->orderBy('id'),
        ]);

        return view('support.show', [
            'title' => $ticket->subject,
            'ticket' => $ticket,
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket)
    {
        abort_if($ticket->user_id !== $request->user()->id, 404);
        abort_unless($ticket->isOpen(), 403);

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

        $message = SupportTicketMessage::create([
            'support_ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'body' => $body,
            'is_staff' => false,
            'is_internal' => false,
        ]);

        $this->attachments->storeUploadedFiles($message, $files);

        return back()->with('status', 'Message sent.');
    }

    public function downloadAttachment(Request $request, SupportTicket $ticket, SupportTicketAttachment $attachment): StreamedResponse
    {
        abort_if($ticket->user_id !== $request->user()->id, 404);
        $attachment->load('message');
        abort_if(! $attachment->message || (int) $attachment->message->support_ticket_id !== (int) $ticket->id, 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_filename);
    }

    private function notifySupportTeamNewTicket(SupportTicket $ticket, string $userEmail, int $attachmentCount): void
    {
        $to = config('stackpilot.support.notify_email');
        if (! is_string($to) || $to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $url = url('/admin/support-tickets/'.$ticket->id);
        $extra = $attachmentCount > 0 ? "\nAttachments: {$attachmentCount} file(s)\n" : "\n";
        $text = "New support ticket #{$ticket->id}\n"
            ."From: {$userEmail}\n"
            ."Subject: {$ticket->subject}\n"
            .$extra
            ."Open in admin: {$url}\n";

        try {
            Mail::raw($text, function ($message) use ($to, $ticket): void {
                $message->to($to)->subject("[sshship] New ticket #{$ticket->id}: {$ticket->subject}");
            });
        } catch (\Throwable) {
        }
    }
}
