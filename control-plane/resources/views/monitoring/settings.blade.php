@extends('layouts.app')

@section('title', 'Alert delivery')
@section('description', 'Configure how monitoring alerts are delivered.')

@section('breadcrumb')
    <span class="text-sm text-slate-400">{{ __('Alert delivery') }}</span>
@endsection

@section('topbar-actions')
    @if($observatoryUrl)
        <a href="{{ $observatoryUrl }}" class="btn-primary-sm" title="{{ __('Open Observatory') }}">
            {{ __('Open Observatory') }}
        </a>
    @endif
@endsection

@section('content')
<div class="w-full max-w-3xl space-y-6">
    @if (session('status'))
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 px-4 py-3 text-sm text-slate-300">
            {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-red-500/30 bg-red-950/30 px-4 py-3 text-sm text-red-300">
            {{ session('error') }}
        </div>
    @endif

    <div class="space-y-1">
        <h1 class="text-xl font-semibold text-slate-50">{{ __('Where should alerts go?') }}</h1>
        <p class="text-sm text-slate-400">
            {{ __('Pick how you hear about problems with your servers. These settings apply to every server; the bell in the top bar always shows alerts too.') }}
        </p>
        @if($observatoryUrl)
            <p class="text-xs text-slate-500">
                {{ __('Charts, uptime and alert rules live in') }}
                <a href="{{ $observatoryUrl }}" class="text-sky-400 hover:text-sky-300">{{ __('Observatory →') }}</a>
            </p>
        @endif
    </div>

    @include('monitoring.partials.push-card')

    <form method="POST" action="{{ route('monitoring.alert-email') }}"
          class="rounded-xl border border-slate-800 bg-slate-900/50 p-4 sm:p-5 space-y-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="alert_channels_present" value="1">

        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-100">{{ __('Email, Slack & Discord') }}</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">{{ __('Team channels and your inbox. Push notifications above get the same critical alerts.') }}</p>
            </div>
            <button type="submit" class="btn-primary-sm w-full sm:w-auto shrink-0">
                {{ __('Save') }}
            </button>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
            <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 cursor-pointer">
                <input type="checkbox" name="alert_channel_email" value="1"
                       @checked(old('alert_channel_email', $user->alert_channel_email ?? $user->infra_email_enabled ?? true))
                       class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500">
                <span>
                    <span class="block text-xs font-medium text-slate-200">Email</span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">{{ __('Summaries + downtime mail') }}</span>
                </span>
            </label>
            <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 cursor-pointer">
                <input type="checkbox" name="alert_channel_slack" value="1"
                       @checked(old('alert_channel_slack', $user->alert_channel_slack ?? false))
                       class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500">
                <span>
                    <span class="block text-xs font-medium text-slate-200">Slack</span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">{{ __('Incoming webhook for all servers') }}</span>
                </span>
            </label>
            <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 cursor-pointer">
                <input type="checkbox" name="alert_channel_discord" value="1"
                       @checked(old('alert_channel_discord', $user->alert_channel_discord ?? false))
                       class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500">
                <span>
                    <span class="block text-xs font-medium text-slate-200">Discord</span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">{{ __('Webhook for all servers') }}</span>
                </span>
            </label>
        </div>

        <div class="grid gap-3 lg:grid-cols-2">
            <div class="space-y-1">
                <label for="alert_email" class="block text-[11px] font-medium text-slate-400">{{ __('Alert email') }}</label>
                <input id="alert_email" name="alert_email" type="email"
                       value="{{ old('alert_email', $user->alert_email) }}"
                       placeholder="{{ $user->email }}"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
            </div>
            <div class="space-y-1">
                <label for="infra_email_digest_minutes" class="block text-[11px] font-medium text-slate-400">{{ __('Email summary every') }}</label>
                <select id="infra_email_digest_minutes" name="infra_email_digest_minutes"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
                    @php
                        $digestMins = (int) old('infra_email_digest_minutes', $user->infra_email_digest_minutes ?? 30);
                        $digestOptions = [15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 720 => '12 hours'];
                        if (! array_key_exists($digestMins, $digestOptions) && $digestMins >= 5) {
                            $digestOptions[$digestMins] = $digestMins.' minutes';
                            ksort($digestOptions);
                        }
                    @endphp
                    @foreach($digestOptions as $mins => $label)
                        <option value="{{ $mins }}" @selected($digestMins === $mins)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-1 lg:col-span-2">
                <label for="unreachable_alert_cooldown_minutes" class="block text-[11px] font-medium text-slate-400">{{ __('Unreachable reminder every') }}</label>
                <select id="unreachable_alert_cooldown_minutes" name="unreachable_alert_cooldown_minutes"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
                    @php
                        $unreachableMins = (int) old('unreachable_alert_cooldown_minutes', $user->unreachable_alert_cooldown_minutes ?? 360);
                        $unreachableOptions = [
                            60 => '1 hour',
                            120 => '2 hours',
                            240 => '4 hours',
                            360 => '6 hours',
                            720 => '12 hours',
                            1440 => '24 hours',
                        ];
                        if (! array_key_exists($unreachableMins, $unreachableOptions) && $unreachableMins >= 60) {
                            $unreachableOptions[$unreachableMins] = $unreachableMins.' minutes';
                            ksort($unreachableOptions);
                        }
                    @endphp
                    @foreach($unreachableOptions as $mins => $label)
                        <option value="{{ $mins }}" @selected($unreachableMins === $mins)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-1">
                <label for="alert_slack_webhook" class="block text-[11px] font-medium text-slate-400">{{ __('Slack webhook URL') }}</label>
                <input id="alert_slack_webhook" name="alert_slack_webhook" type="url"
                       value="{{ old('alert_slack_webhook', $user->alert_slack_webhook) }}"
                       placeholder="{{ __('https://hooks.slack.com/services/…') }}"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500 font-mono">
                @error('alert_slack_webhook')<p class="text-[11px] text-red-400">{{ $message }}</p>@enderror
            </div>
            <div class="space-y-1">
                <label for="alert_discord_webhook" class="block text-[11px] font-medium text-slate-400">{{ __('Discord webhook URL') }}</label>
                <input id="alert_discord_webhook" name="alert_discord_webhook" type="url"
                       value="{{ old('alert_discord_webhook', $user->alert_discord_webhook) }}"
                       placeholder="{{ __('https://discord.com/api/webhooks/…') }}"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500 font-mono">
                @error('alert_discord_webhook')<p class="text-[11px] text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>
    </form>

    {{-- Phone & chat: SMS, WhatsApp, Telegram --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/50 p-4 sm:p-5 space-y-4">
        <div>
            <h2 class="text-sm font-semibold text-slate-100">{{ __('Phone & chat alerts') }}</h2>
            <p class="mt-0.5 text-[11px] text-slate-500">
                {{ __('Critical alerts by SMS or WhatsApp, and every alert on Telegram (free). Billing renewal reminders use the same channels.') }}
            </p>
        </div>

        {{-- Telegram: one-tap connect --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-3">
            <div class="min-w-0">
                <p class="text-xs font-semibold text-slate-200">Telegram</p>
                <p class="text-[11px] text-slate-500">
                    @if (! $telegramReady)
                        {{ __('Not set up on this instance yet.') }}
                    @elseif ($user->telegram_chat_id)
                        {{ __('Connected. Alerts arrive in your chat with the bot.') }}
                    @else
                        {{ __('Tap connect, then press Start in Telegram.') }}
                    @endif
                </p>
            </div>
            @if ($telegramReady)
                @if ($user->telegram_chat_id)
                    <form method="POST" action="{{ route('monitoring.telegram.disconnect') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg border border-slate-700 px-3 py-1.5 text-[11px] text-slate-300 hover:border-slate-500">{{ __('Disconnect') }}</button>
                    </form>
                @else
                    <a href="{{ route('monitoring.telegram.connect') }}" target="_blank" rel="noopener"
                       class="rounded-lg bg-sky-500 px-3 py-1.5 text-[11px] font-semibold text-slate-950 hover:bg-sky-400">{{ __('Connect Telegram') }}</a>
                @endif
            @endif
        </div>

        <form method="POST" action="{{ route('monitoring.phone-chat') }}" class="space-y-3">
            @csrf
            @method('PUT')
            <div class="grid gap-2 sm:grid-cols-[180px_1fr]">
                <div class="space-y-1">
                    <label for="phone_country" class="block text-[11px] font-medium text-slate-400">{{ __('Country') }}</label>
                    <select id="phone_country" name="phone_country"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
                        @foreach (collect(\App\Support\Markets::COUNTRIES)->sortBy(fn ($c) => $c[0]) as $code => $c)
                            <option value="{{ $code }}" @selected(old('phone_country', $phoneCountry) === $code)>{{ $c[0] }} (+{{ $c[2] }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-1">
                    <label for="alert_sms_phone" class="block text-[11px] font-medium text-slate-400">{{ __('Mobile number') }}</label>
                    <input id="alert_sms_phone" name="alert_sms_phone" type="tel" inputmode="tel" autocomplete="tel"
                           value="{{ old('alert_sms_phone', $user->alert_sms_phone) }}"
                           placeholder="{{ __('Local number, or +country code') }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500 font-mono">
                    @error('alert_sms_phone')<p class="text-[11px] text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid gap-2 sm:grid-cols-3">
                <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 {{ $smsProvider ? 'cursor-pointer' : 'opacity-50' }}">
                    <input type="checkbox" name="alert_channel_sms" value="1" class="mt-0.5" @checked($user->alert_channel_sms) @disabled(! $smsProvider)>
                    <span><span class="block text-xs text-slate-200">{{ __('SMS') }}</span>
                        <span class="block text-[11px] text-slate-500">{{ $smsProvider ? __('Critical alerts only') : __('Not set up yet') }}</span></span>
                </label>
                <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 {{ $whatsappReady ? 'cursor-pointer' : 'opacity-50' }}">
                    <input type="checkbox" name="alert_channel_whatsapp" value="1" class="mt-0.5" @checked($user->alert_channel_whatsapp) @disabled(! $whatsappReady)>
                    <span><span class="block text-xs text-slate-200">WhatsApp</span>
                        <span class="block text-[11px] text-slate-500">{{ $whatsappReady ? __('Critical alerts only') : __('Not set up yet') }}</span></span>
                </label>
                <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 {{ $user->telegram_chat_id ? 'cursor-pointer' : 'opacity-50' }}">
                    <input type="checkbox" name="alert_channel_telegram" value="1" class="mt-0.5" @checked($user->alert_channel_telegram) @disabled(! $user->telegram_chat_id)>
                    <span><span class="block text-xs text-slate-200">Telegram</span>
                        <span class="block text-[11px] text-slate-500">{{ $user->telegram_chat_id ? __('All alerts') : __('Connect first') }}</span></span>
                </label>
            </div>

            <button type="submit" class="rounded-lg border border-slate-700 px-3 py-1.5 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                {{ __('Save phone & chat settings') }}
            </button>
        </form>
    </div>
</div>
@endsection
