@extends('layouts.app')
@section('title', 'Edit status page')
@section('description', 'Update which uptime checks appear on this status page.')

@section('breadcrumb')
    <a href="{{ route('uptime.index', ['tab' => 'pages']) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Uptime</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">{{ $page->name }}</span>
@endsection

@section('topbar-actions')
    <a href="{{ url('/status/'.$page->slug).($page->is_public ? '' : '?token='.$page->access_token) }}"
       target="_blank" rel="noopener"
       class="btn-secondary-sm">
        Open page
    </a>
@endsection

@section('content')
<div class="w-full max-w-3xl space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">Edit status page</h1>
        <p class="text-sm text-slate-500 mt-1 font-mono">/status/{{ $page->slug }}</p>
        <p class="text-[11px] text-slate-500 mt-1">
            {{ $page->is_public ? 'Public link' : 'Private link (token required)' }}
        </p>
    </div>

    @if (session('status'))
        <div class="panel border-sky-500/25 bg-sky-500/5 px-4 py-3 text-sm text-sky-100">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('status-pages.update', $page) }}" class="space-y-6">
        @csrf
        @method('PUT')

        <div class="panel p-6 space-y-4">
            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="text-xs text-slate-300 font-medium" for="sp-name">Name</label>
                    <input id="sp-name" name="name" value="{{ old('name', $page->name) }}" required class="field">
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs text-slate-300 font-medium">Visibility</label>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-300 mt-2 cursor-pointer">
                        <input type="checkbox" name="is_public" value="1" {{ old('is_public', $page->is_public) ? 'checked' : '' }}
                               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-sky-500 focus:ring-sky-500/50">
                        Public page (anyone with the link)
                    </label>
                </div>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs text-slate-300 font-medium" for="sp-desc">Description <span class="text-slate-600 font-normal">(optional)</span></label>
                <textarea id="sp-desc" name="description" rows="3" class="field">{{ old('description', $page->description) }}</textarea>
            </div>
        </div>

        <div class="panel overflow-hidden">
            <div class="border-b border-slate-800 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-200">Uptime checks</h2>
                <p class="text-xs text-slate-500 mt-0.5">Select which checks appear on the page.</p>
            </div>
            @if($checks->isEmpty())
                <div class="px-6 py-10 text-center text-sm text-slate-500">
                    No uptime checks yet.
                    <a class="text-sky-400 hover:text-sky-300 ml-1" href="{{ route('uptime.create') }}">Create one →</a>
                </div>
            @else
                <div class="p-6 grid md:grid-cols-2 gap-3">
                    @php $selected = collect($page->items)->pluck('uptime_check_id')->all(); @endphp
                    @foreach($checks as $c)
                        <label class="flex items-center gap-3 rounded-lg border border-slate-800 bg-slate-950/40 px-4 py-3 cursor-pointer hover:border-slate-600 hover:bg-slate-950 transition-colors has-[:checked]:border-sky-500/40 has-[:checked]:bg-sky-500/5">
                            <input type="checkbox" name="check_ids[]" value="{{ $c->id }}"
                                   {{ in_array($c->id, old('check_ids', $selected), true) ? 'checked' : '' }}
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
            @endif
        </div>

        <div class="flex items-center gap-3">
            <button type="submit" class="btn-primary">Save changes</button>
            <a href="{{ route('uptime.index', ['tab' => 'pages']) }}" class="btn-ghost">Back</a>
        </div>
    </form>

    <div class="rounded-xl border border-red-900/40 bg-red-950/20 p-5">
        <h2 class="text-sm font-semibold text-red-200">Delete status page</h2>
        <p class="mt-1 text-xs text-red-300/80">Removes this page. Uptime checks themselves are not deleted.</p>
        <form method="POST" action="{{ route('status-pages.destroy', $page) }}" class="mt-4"
              onsubmit="return confirm('Delete this status page permanently?');">
            @csrf
            @method('DELETE')
            <button type="submit"
                    class="rounded-lg border border-red-800 bg-red-950/50 px-4 py-2 text-sm font-semibold text-red-200 hover:bg-red-950 transition-colors">
                Delete status page
            </button>
        </form>
    </div>
</div>
@endsection
