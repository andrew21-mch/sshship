@php
    $success = (bool) $success;
    $statusText = $success ? 'Deployment succeeded' : 'Deployment failed';
    $url = url("/projects/{$project->id}/deployments/{$deployment->id}");
    $sha = $deployment->deployed_sha ? substr($deployment->deployed_sha, 0, 7) : 'n/a';
    $dur = $deployment->duration() ?? 'n/a';

    $subject = $subject ?? $statusText.' | '.((string) $project->name);
    $preheader = $preheader ?? ($success ? 'Your deployment completed successfully.' : 'Your deployment failed — view details.');
@endphp

@extends('emails.layouts.base', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', $statusText)

@section('intro')
    <div class="panel">
        <div><strong>Project:</strong> {{ $project->name }}</div>
        <div><strong>Server:</strong> {{ $project->server?->name ?? '—' }}</div>
        <div><strong>Deployment:</strong> #{{ $deployment->id }}</div>
        <div><strong>SHA:</strong> <span class="mono">{{ $sha }}</span></div>
        <div><strong>Duration:</strong> {{ $dur }}</div>
        @if(! $success && $deployment->error_message)
            <div style="margin-top:10px; border: 1px solid rgba(248,113,113,0.35); background: rgba(248,113,113,0.08); border-radius: 12px; padding: 10px 12px;">
                <strong>Error:</strong> {{ $deployment->error_message }}
            </div>
        @endif
    </div>
@endsection

@section('cta')
    <div style="margin-top:16px;">
        <a class="btn" href="{{ $url }}">View deployment</a>
    </div>
    <div class="tiny muted" style="margin-top:12px;">
        You’re receiving this because deployment notifications are enabled for this project.
    </div>
@endsection

