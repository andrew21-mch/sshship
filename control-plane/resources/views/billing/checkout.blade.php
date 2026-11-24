@extends('layouts.app')
@section('title', 'Checkout')

@php
    $fmt = function (?array $q) {
        if (! $q) return null;
        $zero = \App\Support\Markets::isZeroDecimal($q['currency']);
        return number_format($q['amount'], $zero ? 0 : 2).' '.$q['currency'];
    };
    $firstAvailable = collect($options)->first(fn ($o) => $o['quote'] !== null);
    $selected = old('gateway', $firstAvailable['code'] ?? null);
@endphp

@section('content')
<div class="max-w-xl mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">{{ __('Checkout') }}</h1>
        <p class="mt-1 text-sm text-slate-400">
            {!! __('Upgrade :team to :plan (:interval).', [
                'team' => '<span class="text-slate-200">'.e($billTeam->name).'</span>',
                'plan' => '<span class="text-slate-200">'.e($plan->name).'</span>',
                'interval' => e(__($interval)),
            ]) !!}
        </p>
    </div>

    @if (session('error'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ session('error') }}</div>
    @endif

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
        {{-- Country drives which local methods and currency are offered. --}}
        <form method="GET" action="{{ route('billing.checkout', [$billTeam, $plan->code, $interval]) }}" class="space-y-1.5">
            <label for="country" class="block text-xs font-medium text-slate-300">{{ __('Country you are paying from') }}</label>
            <select id="country" name="country" onchange="this.form.submit()"
                    class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500">
                @foreach ($countries as $c)
                    <option value="{{ $c }}" @selected($c === $country)>{{ \App\Support\Markets::name($c) }}</option>
                @endforeach
                @unless ($countries->contains($country))
                    <option value="{{ $country }}" selected>{{ \App\Support\Markets::name($country) }}</option>
                @endunless
            </select>
            <noscript><button type="submit" class="mt-2 text-xs text-sky-400">{{ __('Update') }}</button></noscript>
        </form>

        @if (count($options) === 0)
            <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">
                {{ __('Online payment is not available for :country yet.', ['country' => \App\Support\Markets::name($country)]) }}
                <a href="{{ route('support.index') }}" class="underline">{{ __('Contact support') }}</a> {{ __('and we\'ll sort out an alternative.') }}
            </div>
        @else
            <form method="POST" action="{{ route('billing.checkout.start', [$billTeam, $plan->code, $interval]) }}" class="space-y-4" data-billing-checkout>
                @csrf
                <input type="hidden" name="country" value="{{ $country }}">

                <div class="space-y-2">
                    <p class="text-xs font-medium text-slate-300">{{ __('Payment method') }}</p>
                    @foreach ($options as $o)
                        <label class="flex items-center justify-between gap-3 rounded-xl border border-slate-800 bg-slate-950/40 px-4 py-3 transition-colors {{ $o['quote'] ? 'cursor-pointer hover:border-slate-700' : 'opacity-50 cursor-not-allowed' }}">
                            <span class="flex items-center gap-3 min-w-0">
                                <input type="radio" name="gateway" value="{{ $o['code'] }}" class="h-4 w-4 text-emerald-500"
                                       data-accepts-phone="{{ $o['accepts_phone'] ? '1' : '0' }}"
                                       data-needs-phone="{{ $o['needs_phone'] ? '1' : '0' }}"
                                       @checked($selected === $o['code']) @disabled(! $o['quote'])>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-slate-200">{{ __($o['label']) }}</span>
                                    <span class="block text-[11px] text-slate-500">{{ __($o['description']) }}</span>
                                </span>
                            </span>
                            <span class="text-right shrink-0">
                                @if ($o['quote'])
                                    <span class="block text-sm font-bold font-mono text-slate-50">{{ $fmt($o['quote']) }}</span>
                                @else
                                    <span class="block text-[11px] text-slate-500">{{ __('Price unavailable') }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                    @error('gateway')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>

                <div class="space-y-1.5" data-mobile-wallet-fields>
                    <label class="block text-xs font-medium text-slate-300" for="mobile_wallet_number">{{ __('Mobile Money number') }}</label>
                    <div class="flex">
                        @if ($dialCode)
                            <span class="inline-flex items-center rounded-l-lg border border-r-0 border-slate-700 bg-slate-900 px-3 text-sm text-slate-400 font-mono">+{{ $dialCode }}</span>
                        @endif
                        <input id="mobile_wallet_number" name="mobile_wallet_number" type="tel" inputmode="tel" autocomplete="tel"
                               value="{{ old('mobile_wallet_number') }}"
                               placeholder="{{ __('Your wallet number') }}"
                               class="w-full {{ $dialCode ? 'rounded-r-lg' : 'rounded-lg' }} border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                    </div>
                    <p class="text-[11px] text-slate-500">{{ __('You\'ll get a prompt on this phone to approve the payment.') }}</p>
                    @error('mobile_wallet_number')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>

                <button type="submit" class="w-full btn-primary" @disabled(! $firstAvailable)>{{ __('Continue') }}</button>
            </form>
        @endif

        <p class="text-[11px] text-slate-500">{{ __('Base price :price USD. Local prices are fixed in your currency where shown.', ['price' => '$'.number_format($usd, 2)]) }}</p>
    </div>

    <div class="text-xs text-slate-500">
        {{ __('Mobile Money: approve the prompt on your phone. Card and bank: you\'ll finish on the provider\'s secure page. Your plan activates automatically as soon as the payment is confirmed.') }}
    </div>
</div>
@endsection
