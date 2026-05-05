@php $name = isset($recipientName) ? trim((string) $recipientName) : ''; @endphp
Hello {{ $name !== '' ? $name : 'there' }},

New support ticket #{{ $ticket->id }}
From: {{ $fromEmail }}
Subject: {{ $ticket->subject }}
Attachments: {{ (int) $attachmentCount }}

Open in admin:
{{ $adminUrl }}

