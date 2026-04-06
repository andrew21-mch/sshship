@php
    $stripeKey = (string) config('cashier.key', '');
    $stripeSecret = (string) config('cashier.secret', '');

    $stripeLooksTest =
        str_starts_with($stripeKey, 'pk_test_') ||
        str_starts_with($stripeSecret, 'sk_test_');

    $nonProdEnv = ! app()->environment('production');

    $show = $stripeLooksTest || $nonProdEnv;
@endphp

@if ($show)
    <div class="w-full border-b border-amber-500/30 bg-amber-500/10 text-amber-200">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-2 text-xs sm:text-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5">
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center rounded-full bg-amber-500/20 px-2 py-0.5 text-[11px] font-semibold tracking-wide text-amber-200">
                    TEST MODE
                </span>
                <span class="text-amber-100/90">
                    Payments are not live. Do not enter real card details.
                </span>
            </div>
            <div class="text-amber-100/70">
                Env: <span class="font-semibold">{{ app()->environment() }}</span>
            </div>
        </div>
    </div>
@endif

