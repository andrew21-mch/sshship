@php $name = isset($recipientName) ? trim((string) $recipientName) : ''; @endphp
Hello {{ $name !== '' ? $name : 'there' }},

Verify your email address to finish setting up your sshship account.

Verify:
{{ $verifyUrl }}

