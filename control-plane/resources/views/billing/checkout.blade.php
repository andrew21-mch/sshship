@extends('layouts.app')
@section('title', 'Checkout')

@section('content')
<div class="max-w-xl mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">Checkout</h1>
        <p class="mt-1 text-sm text-slate-400">
            Pay with MTN / Orange Mobile Money (Cameroon) to upgrade <span class="text-slate-200">{{ $billTeam->name }}</span>.
        </p>
    </div>

    @if (session('error'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ session('error') }}</div>
    @endif

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs text-slate-400 uppercase tracking-wider font-semibold">{{ $plan->name }}</p>
                <p class="text-sm text-slate-300 mt-1">{{ ucfirst($interval) }} · Base price <span class="font-mono text-slate-200">${{ number_format($usd, 2) }}</span></p>
            </div>
            <div class="text-right">
                <p class="text-xs text-slate-500">Charge amount (XAF)</p>
                <p class="text-lg font-bold text-slate-50 font-mono">{{ number_format($xaf) }} XAF</p>
            </div>
        </div>

        <form method="POST" action="{{ route('billing.checkout.start', [$billTeam, $plan->code, $interval]) }}" class="space-y-4">
            @csrf

            <div class="space-y-2">
                <p class="text-xs font-medium text-slate-300">Payment method</p>
                <div class="grid sm:grid-cols-2 gap-2">
                    <label class="flex items-center gap-3 rounded-xl border border-slate-800 bg-slate-950/40 px-4 py-3 cursor-pointer hover:border-slate-700 transition-colors">
                        <input type="radio" name="payment_method" value="momo" class="h-4 w-4 text-emerald-500"
                               @checked(old('payment_method', 'momo') === 'momo')>
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-yellow-400/15 border border-yellow-400/30">
                                    <span class="text-[10px] font-black text-yellow-300">MTN</span>
                                </span>
                                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-orange-400/15 border border-orange-400/30">
                                    <span class="text-[10px] font-black text-orange-300">OM</span>
                                </span>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-slate-200">Mobile Money</p>
                                <p class="text-[11px] text-slate-500">MTN / Orange (CM)</p>
                            </div>
                        </div>
                    </label>
                    <label class="flex items-center gap-3 rounded-xl border border-slate-800 bg-slate-950/40 px-4 py-3 cursor-pointer hover:border-slate-700 transition-colors">
                        <input type="radio" name="payment_method" value="card" class="h-4 w-4 text-emerald-500"
                               @checked(old('payment_method') === 'card')>
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-500/15 border border-indigo-500/30 shrink-0">
                                <svg class="h-4 w-4 text-indigo-300" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M3 6.75A2.75 2.75 0 0 1 5.75 4h12.5A2.75 2.75 0 0 1 21 6.75v10.5A2.75 2.75 0 0 1 18.25 20H5.75A2.75 2.75 0 0 1 3 17.25V6.75Zm2.5.75v.75h15V7.5h-15Zm0 3v5.75c0 .69.56 1.25 1.25 1.25h11.5c.69 0 1.25-.56 1.25-1.25V10.5h-15Zm2.25 4.25a.75.75 0 0 1 .75-.75h3.25a.75.75 0 0 1 0 1.5H8.5a.75.75 0 0 1-.75-.75Z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-slate-200">Card</p>
                                <p class="text-[11px] text-slate-500">Stripe Checkout</p>
                            </div>
                        </div>
                    </label>
                </div>
                @error('payment_method')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="mobile_wallet_number">Mobile wallet number</label>
                <input id="mobile_wallet_number" name="mobile_wallet_number" type="text"
                       value="{{ old('mobile_wallet_number') }}"
                       placeholder="2376XXXXXXXX"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                <p class="text-[11px] text-slate-500">Include country code. Example: <code class="text-slate-400">237680657567</code></p>
                @error('mobile_wallet_number')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>

            <button type="submit"
                    class="w-full rounded-lg bg-emerald-500 px-4 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Continue
            </button>
        </form>
    </div>

    <div class="text-xs text-slate-500">
        After submitting, you’ll receive a prompt on your phone to authorize the payment.
        If the payment takes a moment, the system will confirm it automatically.
    </div>
</div>

<script>
(function () {
    const phoneWrap = document.getElementById('mobile_wallet_number')?.closest('.space-y-1\\.5');
    function sync() {
        const method = document.querySelector('input[name="payment_method"]:checked')?.value || 'momo';
        if (!phoneWrap) return;
        phoneWrap.style.display = method === 'momo' ? '' : 'none';
    }
    document.querySelectorAll('input[name="payment_method"]').forEach(r => r.addEventListener('change', sync));
    sync();
})();
</script>
@endsection

