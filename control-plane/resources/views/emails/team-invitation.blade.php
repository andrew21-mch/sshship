@php
    $inviteUrl = url(route('teams.invite', ['token' => $member->invite_token], false));
    $subject = $subject ?? sprintf('Invitation to join %s | sshship', $team->name);
    $preheader = $preheader ?? sprintf('You were invited to join %s as %s.', $team->name, $roleLabel);
@endphp

@extends('emails.layouts.base', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', 'Team invitation')

@section('intro')
    <div>
        {!! __('You’ve been invited to join the workspace :team on sshship as :role.', ['team' => '<strong>'.e($team->name).'</strong>', 'role' => '<strong>'.e($roleLabel).'</strong>']) !!}
    </div>
@endsection

@section('cta')
    <div style="margin-top:16px;">
        <a class="btn" href="{{ $inviteUrl }}">{{ __('Accept invitation') }}</a>
    </div>
    <div class="tiny muted" style="margin-top:12px;">
        {{ __('If the button doesn’t work, copy this link into your browser:') }}
        <div style="margin-top:6px; word-break: break-all;"><a href="{{ $inviteUrl }}">{{ $inviteUrl }}</a></div>
    </div>
@endsection
