@extends('layouts.app')
@section('title', 'Edit status page')

@section('content')
<div class="w-full space-y-6">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Edit status page</h1>
            <p class="text-sm text-slate-500 mt-1 font-mono">/{{ $page->slug }}</p>
        </div>
        <div class="text-right">
            <a href="{{ url('/status/'.$page->slug).($page->is_public ? '' : '?token='.$page->access_token) }}"
               target="_blank"
               class="inline-flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                Open page →
            </a>
            <p class="text-[11px] text-slate-500 mt-1">
                {{ $page->is_public ? 'Public' : 'Private link (token required)' }}
            </p>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('status-pages.update', $page) }}" class="space-y-6">
        @csrf
        @method('PUT')

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-4">
            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label class="text-xs text-slate-300 font-medium">Name</label>
                    <input name="name" value="{{ old('name', $page->name) }}" required
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-xs text-slate-300 font-medium">Visibility</label>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-300 mt-1">
                        <input type="checkbox" name="is_public" value="1" {{ old('is_public', $page->is_public) ? 'checked' : '' }}
                               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
                        Public page
                    </label>
                </div>
            </div>

            <div class="space-y-1">
                <label class="text-xs text-slate-300 font-medium">Description (optional)</label>
                <textarea name="description" rows="3"
                          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">{{ old('description', $page->description) }}</textarea>
            </div>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="border-b border-slate-800 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-200">Uptime checks</h2>
                <p class="text-xs text-slate-500 mt-0.5">Select checks to display on the page.</p>
            </div>
            <div class="p-6 grid md:grid-cols-2 gap-3">
                @php $selected = collect($page->items)->pluck('uptime_check_id')->all(); @endphp
                @foreach($checks as $c)
                    <label class="flex items-center gap-3 rounded-lg border border-slate-800 bg-slate-950/40 px-4 py-3 cursor-pointer hover:bg-slate-950 transition-colors">
                        <input type="checkbox" name="check_ids[]" value="{{ $c->id }}"
                               {{ in_array($c->id, old('check_ids', $selected), true) ? 'checked' : '' }}
                               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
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
        </div>

        <div class="flex items-center gap-3">
            <button type="submit"
                    class="inline-flex items-center gap-2 rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Save
            </button>
            <a href="{{ route('status-pages.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Back</a>
        </div>
    </form>

    <div class="rounded-xl border border-red-900/40 bg-red-950/20 p-5">
        <h2 class="text-sm font-semibold text-red-200">Delete status page</h2>
        <p class="mt-1 text-xs text-red-300/80">Removes this page and its linked checks from the status UI. Uptime checks themselves are not deleted.</p>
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

