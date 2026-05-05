@php $name = isset($recipientName) ? trim((string) $recipientName) : ''; @endphp
Hello {{ $name !== '' ? $name : 'there' }},

You have been invited to join the workspace "{{ $team->name }}" on sshship as {{ $roleLabel }}.

Accept the invitation here:
{{ url(route('teams.invite', ['token' => $member->invite_token], false)) }}

If you did not expect this email, you can ignore it.
