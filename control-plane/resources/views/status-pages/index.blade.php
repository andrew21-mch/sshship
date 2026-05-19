@extends('layouts.app')
@section('title', 'Status pages')

@section('content')
<div class="w-full space-y-6">
    <div class="flex items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Status pages</h1>
            <p class="text-sm text-slate-500 mt-1">Publish uptime checks as a clean status page.</p>
        </div>
        <a href="{{ route('status-pages.create') }}"
           class="inline-flex items-center gap-2 rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            + New status page
        </a>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">{{ session('status') }}</div>
    @endif

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        @if($pages->isEmpty())
            <div class="px-6 py-10 text-center text-sm text-slate-500">
                No status pages yet.
                <a class="text-emerald-400 hover:text-emerald-300 ml-1" href="{{ route('status-pages.create') }}">Create one →</a>
            </div>
        @else
            <table class="w-full text-sm">
                <thead class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800 bg-slate-800/40">
                    <tr>
                        <th class="px-6 py-3 text-left">Name</th>
                        <th class="px-6 py-3 text-left hidden md:table-cell">Visibility</th>
                        <th class="px-6 py-3 text-left hidden lg:table-cell">Slug</th>
                        <th class="px-6 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/40">
                    @foreach($pages as $p)
                        <tr class="hover:bg-slate-800/20">
                            <td class="px-6 py-3">
                                <a href="{{ route('status-pages.edit', $p) }}" class="font-medium text-slate-200 hover:text-emerald-300 transition-colors">
                                    {{ $p->name }}
                                </a>
                                <p class="text-xs text-slate-500 mt-0.5">{{ Str::limit((string) $p->description, 120) }}</p>
                            </td>
                            <td class="px-6 py-3 hidden md:table-cell text-xs text-slate-400">
                                {{ $p->is_public ? 'Public' : 'Private (token)' }}
                            </td>
                            <td class="px-6 py-3 hidden lg:table-cell text-xs text-slate-400 font-mono">{{ $p->slug }}</td>
                            <td class="px-6 py-3 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ url('/status/'.$p->slug).($p->is_public ? '' : '?token='.$p->access_token) }}"
                                       target="_blank"
                                       class="rounded border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                                        View
                                    </a>
                                    <a href="{{ route('status-pages.edit', $p) }}"
                                       class="rounded border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-slate-200 hover:bg-slate-700 transition-colors">
                                        Edit
                                    </a>
                                    <form method="POST" action="{{ route('status-pages.destroy', $p) }}" class="inline"
                                          onsubmit="return confirm('Delete this status page? This cannot be undone.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="rounded border border-red-900/50 bg-red-950/40 px-3 py-1.5 text-xs text-red-300 hover:bg-red-950/70 transition-colors">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="px-6 py-4 border-t border-slate-800">
                {{ $pages->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

