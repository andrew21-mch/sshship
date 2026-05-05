@php $name = isset($recipientName) ? trim((string) $recipientName) : ''; @endphp
Hello {{ $name !== '' ? $name : 'there' }},

We replied to your ticket #{{ $ticket->id }} ({{ $ticket->subject }}):

{{ trim((string) $body) !== '' ? trim((string) $body) : ((int) $attachmentCount > 0 ? '(See attachments in the support thread.)' : '') }}

@if((int) $attachmentCount > 0)
{{ (int) $attachmentCount }} attachment(s) — open the thread to download.
@endif

View the thread:
{{ $threadUrl }}

