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
        <div class="mx-auto flex w-full min-w-0 max-w-7xl flex-col gap-1.5 px-4 py-2 text-xs sm:flex-row sm:items-center sm:justify-between sm:px-6 sm:text-sm lg:px-8">
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full bg-amber-500/20 px-2 py-0.5 text-[11px] font-semibold tracking-wide text-amber-200">
                    TEST MODE
                </span>
                <span class="min-w-0 basis-full text-amber-100/90 sm:basis-auto">
                    Payments are not live. Do not enter real card details.
                </span>
            </div>
            <div class="text-amber-100/70">
                Env: <span class="font-semibold">{{ app()->environment() }}</span>
            </div>
        </div>
    </div>
@endif

