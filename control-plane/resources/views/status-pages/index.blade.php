@extends('layouts.app')
@section('title', 'Status pages')
@section('description', 'Publish uptime checks as a public or private status page.')

@section('breadcrumb')
    <span class="text-slate-400 text-sm">Status pages</span>
@endsection

@section('topbar-actions')
    <a href="{{ route('status-pages.create') }}" class="btn-primary-sm">New status page</a>
@endsection

@section('content')
<div class="w-full space-y-6">
    @if (session('status'))
        <div class="panel border-sky-500/25 bg-sky-500/5 px-4 py-3 text-sm text-sky-100">{{ session('status') }}</div>
    @endif

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Status pages</h1>
        <p class="text-sm text-slate-400 mt-1 max-w-xl">
            Share live Up/Down for selected <a href="{{ route('uptime.index') }}" class="text-sky-400 hover:text-sky-300">uptime checks</a>.
            Good for customers, teammates, or a public “are we up?” link.
        </p>
    </div>

    @if($pages->isEmpty())
        @include('partials.empty-state', [
            'title' => 'No status pages yet',
            'description' => 'Create a page, pick the checks to show, then share the public link or a private token URL.',
            'icon' => 'M4.5 12.75l6 6 9-13.5',
            'ctaHref' => route('status-pages.create'),
            'ctaLabel' => 'Create a status page',
            'secondaryHref' => route('uptime.index'),
            'secondaryLabel' => 'Manage uptime checks →',
        ])
    @else
        <div class="panel overflow-hidden">
            <table class="w-full text-sm">
                <thead class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800 bg-slate-900/80">
                    <tr>
                        <th class="px-6 py-3 text-left">Name</th>
                        <th class="px-6 py-3 text-left hidden md:table-cell">Visibility</th>
                        <th class="px-6 py-3 text-left hidden lg:table-cell">Slug</th>
                        <th class="px-6 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/40">
                    @foreach($pages as $p)
                        <tr class="hover:bg-slate-800/20 transition-colors">
                            <td class="px-6 py-3">
                                <a href="{{ route('status-pages.edit', $p) }}" class="font-medium text-slate-200 hover:text-sky-300 transition-colors">
                                    {{ $p->name }}
                                </a>
                                @if($p->description)
                                    <p class="text-xs text-slate-500 mt-0.5">{{ Str::limit((string) $p->description, 120) }}</p>
                                @endif
                            </td>
                            <td class="px-6 py-3 hidden md:table-cell text-xs text-slate-400">
                                {{ $p->is_public ? 'Public' : 'Private (token)' }}
                            </td>
                            <td class="px-6 py-3 hidden lg:table-cell text-xs text-slate-400 font-mono">{{ $p->slug }}</td>
                            <td class="px-6 py-3 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ url('/status/'.$p->slug).($p->is_public ? '' : '?token='.$p->access_token) }}"
                                       target="_blank" rel="noopener"
                                       class="btn-secondary-sm">
                                        Open
                                    </a>
                                    <a href="{{ route('status-pages.edit', $p) }}" class="btn-secondary-sm">Edit</a>
                                    <form method="POST" action="{{ route('status-pages.destroy', $p) }}" class="inline"
                                          onsubmit="return confirm('Delete this status page? This cannot be undone.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="rounded-lg border border-red-900/50 bg-red-950/40 px-3 py-1.5 text-xs text-red-300 hover:bg-red-950/70 transition-colors">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($pages->hasPages())
                <div class="px-6 py-4 border-t border-slate-800">
                    {{ $pages->links() }}
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
