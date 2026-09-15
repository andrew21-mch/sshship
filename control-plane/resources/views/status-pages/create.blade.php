@extends('layouts.app')
@section('title', 'New status page')
@section('description', 'Publish selected uptime checks on a status page.')

@section('breadcrumb')
    <a href="{{ route('uptime.index', ['tab' => 'pages']) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Uptime</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">New status page</span>
@endsection

@section('content')
<div class="w-full max-w-3xl space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">New status page</h1>
        <p class="text-sm text-slate-400 mt-1">Choose which uptime checks to show, then share the link.</p>
    </div>

    @if($checks->isEmpty())
        @include('partials.empty-state', [
            'title' => 'Add an uptime check first',
            'description' => 'Status pages publish live Up/Down from your probes. Create a check, then come back here.',
            'icon' => 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
            'ctaHref' => route('uptime.create'),
            'ctaLabel' => 'Create an uptime check',
            'secondaryHref' => route('uptime.index'),
            'secondaryLabel' => 'Uptime overview →',
        ])
    @else
    <form method="POST" action="{{ route('status-pages.store') }}" class="space-y-6">
        @csrf

        <div class="panel p-6 space-y-4">
            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="text-xs text-slate-300 font-medium" for="sp-name">Name</label>
                    <input id="sp-name" name="name" value="{{ old('name') }}" required class="field" placeholder="Acme status">
                    @error('name') <p class="text-xs text-red-300">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs text-slate-300 font-medium" for="sp-slug">Slug <span class="text-slate-600 font-normal">(optional)</span></label>
                    <input id="sp-slug" name="slug" value="{{ old('slug') }}" class="field font-mono" placeholder="my-status">
                    @error('slug') <p class="text-xs text-red-300">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs text-slate-300 font-medium" for="sp-desc">Description <span class="text-slate-600 font-normal">(optional)</span></label>
                <textarea id="sp-desc" name="description" rows="3" class="field" placeholder="What this page covers…">{{ old('description') }}</textarea>
            </div>

            <label class="inline-flex items-center gap-2 text-sm text-slate-300 cursor-pointer">
                <input type="checkbox" name="is_public" value="1" {{ old('is_public', '1') ? 'checked' : '' }}
                       class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-sky-500 focus:ring-sky-500/50">
                Public page (anyone with the link)
            </label>
            <p class="text-[11px] text-slate-500 -mt-2">Uncheck for a private link that requires a token.</p>
        </div>

        <div class="panel overflow-hidden">
            <div class="border-b border-slate-800 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-200">Uptime checks</h2>
                <p class="text-xs text-slate-500 mt-0.5">Select at least one check to display.</p>
            </div>
            <div class="p-6 grid md:grid-cols-2 gap-3">
                @foreach($checks as $c)
                    <label class="flex items-center gap-3 rounded-lg border border-slate-800 bg-slate-950/40 px-4 py-3 cursor-pointer hover:border-slate-600 hover:bg-slate-950 transition-colors has-[:checked]:border-sky-500/40 has-[:checked]:bg-sky-500/5">
                        <input type="checkbox" name="check_ids[]" value="{{ $c->id }}"
                               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-sky-500 focus:ring-sky-500/50">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-slate-200 truncate">{{ $c->name }}</p>
                            <p class="text-xs text-slate-500 truncate">
                                {{ strtoupper($c->type) }}
                                @if($c->type === \App\Models\UptimeCheck::TYPE_HTTP)
                                    · {{ $c->url }}
                                @else
                                    · {{ $c->host }}:{{ $c->port }}
                                @endif
                            </p>
                        </div>
                    </label>
                @endforeach
            </div>
            @error('check_ids') <p class="px-6 pb-4 text-xs text-red-300">{{ $message }}</p> @enderror
        </div>

        <div class="flex items-center gap-3">
            <button type="submit" class="btn-primary">Create status page</button>
            <a href="{{ route('uptime.index', ['tab' => 'pages']) }}" class="btn-ghost">Cancel</a>
        </div>
    </form>
    @endif
</div>
@endsection
