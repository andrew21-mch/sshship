@props(['bodyClass' => ''])

<div {{ $attributes->merge(['class' => 'relative border border-slate-800 bg-slate-950']) }} data-docs-snippet>
    <button type="button" data-copy-snippet
            class="absolute right-4 top-3 text-[11px] uppercase tracking-widest text-slate-500 transition-colors hover:text-slate-50">
        Copy
    </button>
    <div data-snippet-body class="overflow-x-auto px-5 py-4 pr-16 font-mono text-[13px] leading-7 text-slate-200 {{ $bodyClass }}">
        {{ $slot }}
    </div>
</div>
