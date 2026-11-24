@php
    $url = is_string($link ?? null) && $link !== '' ? $link : null;
@endphp

@extends('emails.layouts.light', ['subject' => $subject ?? null, 'preheader' => $preheader ?? null, 'recipientName' => $recipientName ?? null])

@section('heading', $title ?? 'Alert')

@section('content')
    <div class="panel" style="margin-top:12px;">
        {!! nl2br(e((string) ($body ?? ''))) !!}
    </div>
@endsection

@section('cta')
    @if($url)
        <div style="margin-top:16px;">
            <a class="btn" href="{{ $url }}">{{ __('Open') }}</a>
        </div>
        <div class="tiny muted" style="margin-top:12px;">
            {{ __('If the button doesn’t work, copy this link into your browser:') }}
            <div style="margin-top:6px; word-break: break-all;"><a href="{{ $url }}">{{ $url }}</a></div>
        </div>
    @endif
@endsection

