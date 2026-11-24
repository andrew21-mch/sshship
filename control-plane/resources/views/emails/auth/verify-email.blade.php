@php
    $subject = 'Verify your email | '.config('app.name', 'sshship');
    $preheader = 'Confirm your email address to finish setting up your account.';
@endphp

@extends('emails.layouts.base', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', 'Verify your email')

@section('intro')
    <div>
        {{ __('Please confirm your email address to finish setting up your sshship account.') }}
    </div>
@endsection

@section('cta')
    <div style="margin-top:16px;">
        <a class="btn" href="{{ $verifyUrl }}">{{ __('Verify email') }}</a>
    </div>
    <div class="tiny muted" style="margin-top:12px;">
        {{ __('If the button doesn’t work, copy this link into your browser:') }}
        <div style="margin-top:6px; word-break: break-all;"><a href="{{ $verifyUrl }}">{{ $verifyUrl }}</a></div>
    </div>
@endsection

