<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="font-family: system-ui, sans-serif; line-height: 1.5; color: #0f172a; max-width: 560px; margin: 0 auto; padding: 24px;">
@php
    $success = (bool) $success;
    $statusText = $success ? 'Deployment succeeded' : 'Deployment failed';
    $badgeBg = $success ? '#10b981' : '#ef4444';
    $url = url("/projects/{$project->id}/deployments/{$deployment->id}");
    $sha = $deployment->deployed_sha ? substr($deployment->deployed_sha, 0, 7) : 'n/a';
    $dur = $deployment->duration() ?? 'n/a';
@endphp

    <div style="margin-bottom: 18px;">
        <div style="font-size: 12px; color: #64748b;">sshship.cloud</div>
        <h1 style="font-size: 18px; margin: 6px 0 0;">{{ $statusText }}</h1>
        <div style="margin-top: 8px;">
            <span style="display:inline-block; background: {{ $badgeBg }}; color: #020617; padding: 4px 10px; border-radius: 999px; font-weight: 700; font-size: 12px;">
                #{{ $deployment->id }}
            </span>
            <span style="margin-left: 8px; color: #64748b; font-size: 12px;">{{ $project->name }}</span>
        </div>
    </div>

    <div style="border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px;">
        <div style="font-size: 13px; color: #334155;">
            <div><strong>Project:</strong> {{ $project->name }}</div>
            <div><strong>Server:</strong> {{ $project->server?->name ?? '—' }}</div>
            <div><strong>SHA:</strong> <span style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', 'Courier New', monospace;">{{ $sha }}</span></div>
            <div><strong>Duration:</strong> {{ $dur }}</div>
            @if(!$success && $deployment->error_message)
                <div style="margin-top: 10px; padding: 10px 12px; border-radius: 10px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;">
                    <strong>Error:</strong> {{ $deployment->error_message }}
                </div>
            @endif
        </div>
    </div>

    <div style="margin-top: 18px;">
        <a href="{{ $url }}"
           style="display: inline-block; background: #10b981; color: #020617; text-decoration: none; padding: 10px 18px; border-radius: 10px; font-weight: 700;">
            View deployment
        </a>
    </div>

    <p style="margin: 16px 0 0; font-size: 12px; color: #64748b;">
        You’re receiving this because deployment notifications are enabled for this project.
    </p>
</body>
</html>

