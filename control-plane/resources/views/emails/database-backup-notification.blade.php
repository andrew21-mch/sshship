@php
    $success = (bool) $success;
    $statusText = $success ? 'Database backup succeeded' : 'Database backup failed';
    $url = $backup->dashboardUrl();
    $server = $backup->targetServer();
    $size = $backup->lastSizeHuman();
    $file = $backup->last_file ?: '—';

    $subject = $subject ?? $statusText.' | '.((string) $backup->name);
    $preheader = $preheader ?? ($success ? 'Your scheduled database backup finished successfully.' : 'A database backup failed — review the output in sshship.');
@endphp

@extends('emails.layouts.base', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', $statusText)

@section('intro')
    <div class="panel">
        <div><strong>Backup:</strong> {{ $backup->name }}</div>
        @if ($backup->project)
            <div><strong>Project:</strong> {{ $backup->project->name }}</div>
        @endif
        <div><strong>Server:</strong> {{ $server?->name ?? '—' }}</div>
        <div><strong>Database:</strong> <span class="mono">{{ $backup->db_type }} / {{ $backup->db_name }}</span></div>
        <div><strong>Archive:</strong> <span class="mono">{{ $file }}</span></div>
        <div><strong>Size:</strong> {{ $size }}</div>
        @if(! $success && $backup->last_output)
            <div style="margin-top:10px; border: 1px solid rgba(248,113,113,0.35); background: rgba(248,113,113,0.08); border-radius: 12px; padding: 10px 12px;">
                <strong>Output:</strong>
                <div class="mono tiny" style="margin-top:6px; white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit($backup->last_output, 1200) }}</div>
            </div>
        @endif
    </div>
@endsection

@section('cta')
    <div style="margin-top:16px;">
        <a class="btn" href="{{ $url }}">View backups</a>
    </div>
    <div class="tiny muted" style="margin-top:12px;">
        You are receiving this because email notifications are enabled for this backup job.
    </div>
@endsection
