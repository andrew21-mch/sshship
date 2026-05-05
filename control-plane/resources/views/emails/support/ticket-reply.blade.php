@php
    $subject = $subject ?? "[sshship] Reply: {$ticket->subject}";
    $preheader = $preheader ?? "We replied to ticket #{$ticket->id}.";
    $bodyBlock = trim((string) $body);
@endphp

@extends('emails.layouts.base', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', 'Support reply')

@section('intro')
    <div>
        We replied to your ticket <strong>#{{ $ticket->id }}</strong> ({{ $ticket->subject }}).
    </div>
@endsection

@section('content')
    <div class="panel" style="margin-top:12px;">
        {!! nl2br(e($bodyBlock !== '' ? $bodyBlock : ($attachmentCount > 0 ? '(See attachments in the support thread.)' : ''))) !!}
    </div>
    @if((int) $attachmentCount > 0)
        <div class="tiny muted" style="margin-top:10px;">
            {{ (int) $attachmentCount }} attachment(s) — open the thread to download.
        </div>
    @endif
@endsection

@section('cta')
    <div style="margin-top:16px;">
        <a class="btn" href="{{ $threadUrl }}">View the thread</a>
    </div>
@endsection

