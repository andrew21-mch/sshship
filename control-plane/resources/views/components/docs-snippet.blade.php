@props(['bodyClass' => ''])

<div {{ $attributes->merge(['class' => 'relative']) }} data-docs-snippet>
    <button type="button" data-copy-snippet
            class="absolute right-3 top-3 text-xs text-slate-500 transition-colors hover:text-slate-50">
        Copy
    </button>
    <div data-snippet-body class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-950 p-4 pr-16 font-mono text-xs leading-7 text-slate-200 {{ $bodyClass }}">
        {{ $slot }}
    </div>
</div>
