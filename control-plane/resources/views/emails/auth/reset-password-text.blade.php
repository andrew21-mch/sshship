@php $name = isset($recipientName) ? trim((string) $recipientName) : ''; @endphp
Hello {{ $name !== '' ? $name : 'there' }},

We received a request to reset your password.
This link expires in {{ (int) ($expireMinutes ?? 60) }} minutes.

Reset:
{{ $resetUrl }}

If you didn’t request this, you can ignore this email.

