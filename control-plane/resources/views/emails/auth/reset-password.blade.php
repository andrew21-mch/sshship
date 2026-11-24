@php
    $subject = 'Reset your password | '.config('app.name', 'sshship');
    $preheader = 'Use this link to reset your password.';
@endphp

@extends('emails.layouts.base', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', 'Reset your password')

@section('intro')
    <div>
        {{ __('We received a request to reset your password. If you didn’t request this, you can ignore this email.') }}
    </div>
@endsection

@section('content')
    <div class="tiny muted" style="margin-top:10px;">
        This reset link expires in {{ (int) ($expireMinutes ?? 60) }} minutes.
    </div>
@endsection

@section('cta')
    <div style="margin-top:16px;">
        <a class="btn" href="{{ $resetUrl }}">{{ __('Reset password') }}</a>
    </div>
    <div class="tiny muted" style="margin-top:12px;">
        {{ __('If the button doesn’t work, copy this link into your browser:') }}
        <div style="margin-top:6px; word-break: break-all;"><a href="{{ $resetUrl }}">{{ $resetUrl }}</a></div>
    </div>
@endsection

