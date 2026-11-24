@php
    $subject = 'New sign-in to your account';
    $preheader = 'Someone signed in to your account — if this was not you, change your password immediately.';
@endphp

@extends('emails.layouts.light', [
    'subject' => $subject,
    'preheader' => $preheader,
    'recipientName' => $user->name,
])

@section('heading', 'New sign-in to your account')

@section('intro')
    <p style="margin:0 0 12px;">{{ __('Your account was just used to sign in.') }}</p>
@endsection

@section('content')
    <div class="panel tiny">
        <p style="margin:0 0 8px;"><strong>{{ __('When:') }}</strong> {{ $loggedInAt }}</p>
        <p style="margin:0 0 8px;"><strong>{{ __('Method:') }}</strong> {{ $via }}</p>
        <p style="margin:0 0 8px;"><strong>{{ __('IP address:') }}</strong> <span class="mono">{{ $ip }}</span></p>
        <p style="margin:0;"><strong>{{ __('Device:') }}</strong> <span class="mono">{{ $userAgent }}</span></p>
    </div>
    <p style="margin:12px 0 0;">
        {{ __('If this was you, you can ignore this email. If you did not sign in, change your password and enable two-factor authentication right away.') }}
    </p>
@endsection

@section('cta')
    <p style="margin:16px 0 0;">
        <a href="{{ route('profile.show') }}" class="btn">{{ __('Account settings') }}</a>
    </p>
@endsection
