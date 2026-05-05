@php
    $success = (bool) $success;
    $statusText = $success ? 'SUCCEEDED' : 'FAILED';
    $url = url("/projects/{$project->id}/deployments/{$deployment->id}");
    $sha = $deployment->deployed_sha ? substr($deployment->deployed_sha, 0, 7) : 'n/a';
    $dur = $deployment->duration() ?? 'n/a';
    $name = isset($recipientName) ? trim((string) $recipientName) : '';
@endphp
Hello {{ $name !== '' ? $name : 'there' }},

Deployment #{{ $deployment->id }} {{ $statusText }}

Project: {{ $project->name }}
Server: {{ $project->server?->name ?? '—' }}
SHA: {{ $sha }}
Duration: {{ $dur }}
@if(!$success && $deployment->error_message)
Error: {{ $deployment->error_message }}
@endif

View:
{{ $url }}

