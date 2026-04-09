@extends('layouts.app')
@section('title', 'New status page')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">New status page</h1>
        <p class="text-sm text-slate-500 mt-1">Choose which uptime checks to publish.</p>
    </div>

    <form method="POST" action="{{ route('status-pages.store') }}" class="space-y-6">
        @csrf

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-4">
            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label class="text-xs text-slate-300 font-medium">Name</label>
                    <input name="name" value="{{ old('name') }}" required
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                    @error('name') <p class="text-xs text-red-300">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs text-slate-300 font-medium">Slug (optional)</label>
                    <input name="slug" value="{{ old('slug') }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500"
                           placeholder="my-status">
                    @error('slug') <p class="text-xs text-red-300">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="space-y-1">
                <label class="text-xs text-slate-300 font-medium">Description (optional)</label>
                <textarea name="description" rows="3"
                          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">{{ old('description') }}</textarea>
            </div>

            <label class="inline-flex items-center gap-2 text-sm text-slate-300">
                <input type="checkbox" name="is_public" value="1" {{ old('is_public', '1') ? 'checked' : '' }}
                       class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
                Public page
            </label>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="border-b border-slate-800 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-200">Uptime checks</h2>
                <p class="text-xs text-slate-500 mt-0.5">Select checks to display on the page.</p>
            </div>
            @if($checks->isEmpty())
                <div class="px-6 py-10 text-center text-sm text-slate-500">
                    No uptime checks yet.
                    <a class="text-emerald-400 hover:text-emerald-300 ml-1" href="{{ route('uptime.create') }}">Create one →</a>
                </div>
            @else
                <div class="p-6 grid md:grid-cols-2 gap-3">
                    @foreach($checks as $c)
                        <label class="flex items-center gap-3 rounded-lg border border-slate-800 bg-slate-950/40 px-4 py-3 cursor-pointer hover:bg-slate-950 transition-colors">
                            <input type="checkbox" name="check_ids[]" value="{{ $c->id }}"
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
            @endif
        </div>

        <div class="flex items-center gap-3">
            <button type="submit"
                    class="inline-flex items-center gap-2 rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Create status page
            </button>
            <a href="{{ route('status-pages.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Cancel</a>
        </div>
    </form>
</div>
@endsection

