@extends('layouts.app')

@section('title', 'Projects')
@section('description', 'Applications configured for Git or upload-based deployments through StackPilot.')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Projects</span>
@endsection

@section('topbar-actions')
    <a href="{{ route('projects.create') }}"
       class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
        New project
    </a>
@endsection

@section('content')
<div class="w-full space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Projects</h1>
        <p class="mt-1 text-sm text-slate-400">
            Each project links a code source (Git or .zip) to a server, deploy path, and build pipeline.
        </p>
    </div>

    @if ($projects->isEmpty())
        <div class="rounded-xl border border-dashed border-slate-700 bg-slate-900/40 py-16 text-center">
            <div class="mx-auto mb-4 h-12 w-12 rounded-full bg-slate-800 flex items-center justify-center">
                <svg class="h-6 w-6 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9.776c.112-.017.227-.026.344-.026h15.812c.117 0 .232.009.344.026m-16.5 0a2.25 2.25 0 00-1.883 2.542l.857 6a2.25 2.25 0 002.227 1.932H19.05a2.25 2.25 0 002.227-1.932l.857-6a2.25 2.25 0 00-1.883-2.542m-16.5 0V6A2.25 2.25 0 016 3.75h3.879a1.5 1.5 0 011.06.44l2.122 2.12a1.5 1.5 0 001.06.44H18A2.25 2.25 0 0120.25 9v.776" />
                </svg>
            </div>
            <p class="text-sm text-slate-400">No projects yet.</p>
            <a href="{{ route('projects.create') }}"
               class="mt-4 inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Create your first project
            </a>
        </div>
    @else
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-800 text-xs text-slate-500">
                        <th class="px-5 py-3 text-left font-medium">Name</th>
                        <th class="px-5 py-3 text-left font-medium">Type</th>
                        <th class="px-5 py-3 text-left font-medium">Server</th>
                        <th class="px-5 py-3 text-left font-medium">Deploy path</th>
                        <th class="px-5 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                @foreach ($projects as $project)
                    <tr class="hover:bg-slate-800/30 transition-colors">
                        <td class="px-5 py-3">
                            <a href="{{ route('projects.show', $project) }}"
                               class="font-medium text-slate-100 text-xs hover:text-emerald-300 transition-colors">
                                {{ $project->name }}
                            </a>
                        </td>
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium
                                {{ $project->deployment_type === 'git' ? 'border-sky-500/30 bg-sky-500/10 text-sky-300' : 'border-violet-500/30 bg-violet-500/10 text-violet-300' }}">
                                {{ strtoupper($project->deployment_type) }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-400">
                            {{ $project->server->name ?? 'Server #'.$project->server_id }}
                        </td>
                        <td class="px-5 py-3">
                            <code class="text-[11px] text-slate-400 font-mono">{{ $project->deploy_path }}</code>
                        </td>
                        <td class="px-5 py-3">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('projects.show', $project) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                                    View
                                </a>
                                <a href="{{ route('projects.edit', $project) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                                    Edit
                                </a>
                                <form method="POST" action="{{ route('projects.destroy', $project) }}"
                                      onsubmit="return confirm('Delete {{ $project->name }}? Deployment history will be removed.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="inline-flex items-center gap-1 rounded-lg border border-red-500/30 px-2.5 py-1 text-[11px] text-red-400 hover:border-red-500/60 hover:text-red-300 transition-colors">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div>{{ $projects->links() }}</div>
    @endif
</div>
@endsection
