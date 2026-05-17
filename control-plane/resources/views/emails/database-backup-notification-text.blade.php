@php
    $success = (bool) $success;
    $statusText = $success ? 'SUCCEEDED' : 'FAILED';
    $url = $backup->dashboardUrl();
    $server = $backup->targetServer();
    $size = $backup->lastSizeHuman();
    $file = $backup->last_file ?: '—';
    $name = isset($recipientName) ? trim((string) $recipientName) : '';
@endphp
Hello {{ $name !== '' ? $name : 'there' }},

Database backup "{{ $backup->name }}" {{ $statusText }}

@if ($backup->project)
Project: {{ $backup->project->name }}
@endif
Server: {{ $server?->name ?? '—' }}
Database: {{ $backup->db_type }} / {{ $backup->db_name }}
Archive: {{ $file }}
Size: {{ $size }}
@if(! $success && $backup->last_output)
Output:
{{ \Illuminate\Support\Str::limit($backup->last_output, 1200) }}
@endif

View backups:
{{ $url }}
