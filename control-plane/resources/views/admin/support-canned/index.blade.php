@extends('layouts.app')
@section('title', 'Canned replies')

@section('content')
<div class="w-full max-w-5xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Canned replies</h1>
            <p class="mt-1 text-sm text-slate-400">Reusable templates for fast support responses.</p>
        </div>
        <form method="GET" action="{{ route('admin.support-canned.index') }}" class="flex gap-2 w-full sm:w-auto">
            <input name="q" value="{{ $q ?? '' }}" placeholder="Search…"
                   class="flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
            <button class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Search
            </button>
        </form>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-3">
        <h2 class="text-sm font-semibold text-slate-200">New canned reply</h2>
        <form method="POST" action="{{ route('admin.support-canned.store') }}" class="space-y-3">
            @csrf
            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-300 mb-1">Title</label>
                    <input name="title" value="{{ old('title') }}" required maxlength="128"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('title')<p class="text-xs text-red-400 mt-1">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-300 mb-1">Body</label>
                    <textarea name="body" rows="6" required maxlength="50000"
                              class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition resize-y">{{ old('body') }}</textarea>
                    @error('body')<p class="text-xs text-red-400 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            <button class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Create
            </button>
        </form>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        @if(($items ?? collect())->isEmpty())
            <div class="px-6 py-12 text-center text-sm text-slate-500">No canned replies yet.</div>
        @else
            <table class="w-full text-sm">
                <thead class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800 bg-slate-800/40">
                    <tr>
                        <th class="px-6 py-3 text-left">Title</th>
                        <th class="px-6 py-3 text-left hidden md:table-cell">Preview</th>
                        <th class="px-6 py-3 text-right"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/40">
                    @foreach($items as $r)
                        <tr class="hover:bg-slate-800/20">
                            <td class="px-6 py-3 text-slate-200 font-medium">{{ $r->title }}</td>
                            <td class="px-6 py-3 hidden md:table-cell text-xs text-slate-400">
                                {{ \Illuminate\Support\Str::limit(trim((string) $r->body), 120) }}
                            </td>
                            <td class="px-6 py-3 text-right">
                                <form method="POST" action="{{ route('admin.support-canned.destroy', $r) }}" onsubmit="return confirm('Delete this canned reply?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-xs text-red-300 hover:text-red-200">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if(is_object($items) && method_exists($items, 'links'))
                <div class="px-6 py-4 border-t border-slate-800">
                    {{ $items->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
@endsection

