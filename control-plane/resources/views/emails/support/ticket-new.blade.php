@php
    $subject = $subject ?? "[sshship] New ticket #{$ticket->id}: {$ticket->subject}";
    $preheader = $preheader ?? "New support ticket from {$fromEmail}.";
@endphp

@extends('emails.layouts.base', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', 'New support ticket')

@section('content')
    <div class="panel" style="margin-top:12px;">
        <div><strong>Ticket:</strong> #{{ $ticket->id }}</div>
        <div><strong>From:</strong> {{ $fromEmail }}</div>
        <div><strong>Subject:</strong> {{ $ticket->subject }}</div>
        <div><strong>Attachments:</strong> {{ (int) $attachmentCount }}</div>
    </div>
@endsection

@section('cta')
    <div style="margin-top:16px;">
        <a class="btn" href="{{ $adminUrl }}">Open in admin</a>
    </div>
@endsection

