@extends('layouts.app')
@section('title', 'Cron jobs — '.$project->name)

@section('breadcrumb')
    <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Projects</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-500 hover:text-slate-300">{{ $project->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">Cron jobs</span>
@endsection

@section('content')
<div class="w-full space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Cron jobs</h1>
            <p class="mt-1 text-sm text-slate-400">Scheduled commands run automatically on <span class="text-slate-200">{{ $project->server?->name ?? 'the project server' }}</span> every minute via the scheduler.</p>
        </div>
        <button onclick="document.getElementById('new-job-form').classList.toggle('hidden')"
                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
            Add job
        </button>
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            <svg class="h-4 w-4 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
            {{ session('status') }}
        </div>
    @endif

    {{-- Add new job form --}}
    <div id="new-job-form" class="hidden rounded-xl border border-slate-800 bg-slate-900/60 p-6">
        <h2 class="text-sm font-semibold text-slate-200 mb-4">New cron job</h2>
        <form method="POST" action="{{ route('cron-jobs.store', $project) }}" class="space-y-4">
            @csrf
            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300" for="new-name">Name</label>
                    <input id="new-name" name="name" type="text" required placeholder="Clear cache"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300" for="new-schedule">
                        Schedule
                        <span class="ml-1 text-slate-600 font-normal">(cron expression)</span>
                    </label>
                    <select id="new-schedule" name="schedule"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition appearance-none">
                        <option value="* * * * *">Every minute</option>
                        <option value="*/5 * * * *">Every 5 minutes</option>
                        <option value="*/15 * * * *">Every 15 minutes</option>
                        <option value="*/30 * * * *">Every 30 minutes</option>
                        <option value="0 * * * *">Every hour</option>
                        <option value="0 */6 * * *">Every 6 hours</option>
                        <option value="0 0 * * *">Daily at midnight</option>
                        <option value="0 8 * * *">Daily at 8am</option>
                        <option value="0 0 * * 0">Weekly (Sunday)</option>
                        <option value="0 0 1 * *">Monthly (1st)</option>
                        <option value="custom">Custom…</option>
                    </select>
                    <input id="new-schedule-custom" name="schedule_custom" type="text"
                           placeholder="*/10 * * * *"
                           class="hidden mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('schedule')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300" for="new-command">Command</label>
                <input id="new-command" name="command" type="text" required
                       placeholder="php artisan schedule:run"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                <p class="text-[11px] text-slate-500">Runs in the project deploy directory on the attached server.</p>
                @error('command')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2.5 cursor-pointer">
                <input type="checkbox" name="enabled" value="1" checked
                       class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500 focus:ring-emerald-500/50">
                <span class="text-sm text-slate-300">Enabled</span>
            </label>
            <div class="flex gap-3 pt-2">
                <button type="submit"
                        class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Save job
                </button>
                <button type="button" onclick="document.getElementById('new-job-form').classList.add('hidden')"
                        class="text-sm text-slate-400 hover:text-slate-200 transition-colors">
                    Cancel
                </button>
            </div>
        </form>
    </div>

    {{-- Jobs list --}}
    @if ($jobs->isEmpty())
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 py-16 text-center">
            <svg class="mx-auto h-10 w-10 text-slate-700 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <p class="text-sm text-slate-400">No cron jobs yet.</p>
            <p class="text-xs text-slate-600 mt-1">Click "Add job" to schedule a recurring command.</p>
        </div>
    @else
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-800 bg-slate-800/50">
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">Name</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">Schedule</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider hidden md:table-cell">Command</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider hidden lg:table-cell">Last run</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">Status</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-slate-400 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                    @foreach ($jobs as $job)
                    <tr class="hover:bg-slate-800/30 transition-colors" id="job-row-{{ $job->id }}">
                        <td class="px-4 py-3.5">
                            <div class="flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full {{ $job->enabled ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                                <span class="font-medium text-slate-200">{{ $job->name }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3.5">
                            <span class="text-slate-300">{{ $job->scheduleHuman() }}</span>
                            <code class="block text-[10px] text-slate-600 font-mono">{{ $job->schedule }}</code>
                        </td>
                        <td class="px-4 py-3.5 hidden md:table-cell">
                            <code class="text-xs text-slate-400 font-mono truncate max-w-xs block">{{ $job->command }}</code>
                        </td>
                        <td class="px-4 py-3.5 hidden lg:table-cell text-xs text-slate-500">
                            {{ $job->last_run_at ? $job->last_run_at->diffForHumans() : '—' }}
                        </td>
                        <td class="px-4 py-3.5">
                            @if ($job->last_status === 'success')
                                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 border border-emerald-500/30 px-2 py-0.5 text-xs text-emerald-400">✓ Success</span>
                            @elseif ($job->last_status === 'failed')
                                <span class="inline-flex items-center gap-1 rounded-full bg-red-500/10 border border-red-500/30 px-2 py-0.5 text-xs text-red-400">✗ Failed</span>
                            @else
                                <span class="text-xs text-slate-600">Never run</span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 text-right">
                            <div class="flex items-center justify-end gap-2">
                                {{-- Run now --}}
                                <button type="button" onclick="runNow({{ $job->id }}, this)"
                                        title="Run now"
                                        class="rounded border border-slate-700 bg-slate-800 px-2.5 py-1 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                                    ▶ Run now
                                </button>
                                {{-- Edit --}}
                                <button type="button" onclick="toggleEdit({{ $job->id }})"
                                        title="Edit"
                                        class="rounded border border-slate-700 bg-slate-800 p-1.5 text-slate-400 hover:text-slate-200 hover:bg-slate-700 transition-colors">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/></svg>
                                </button>
                                {{-- Delete --}}
                                <form method="POST" action="{{ route('cron-jobs.destroy', [$project, $job]) }}"
                                      onsubmit="return confirm('Delete this cron job?')" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Delete"
                                            class="rounded border border-slate-700 bg-slate-800 p-1.5 text-slate-400 hover:text-red-400 hover:border-red-500/40 transition-colors">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>

                    {{-- Inline edit row --}}
                    <tr id="edit-row-{{ $job->id }}" class="hidden bg-slate-900/80">
                        <td colspan="6" class="px-4 py-4">
                            <form method="POST" action="{{ route('cron-jobs.update', [$project, $job]) }}" class="space-y-3">
                                @csrf @method('PUT')
                                <div class="grid md:grid-cols-3 gap-3">
                                    <input name="name" type="text" value="{{ $job->name }}" required placeholder="Name"
                                           class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                                    <select name="schedule"
                                            class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition appearance-none">
                                        @foreach(['* * * * *'=>'Every minute','*/5 * * * *'=>'Every 5 min','*/15 * * * *'=>'Every 15 min','*/30 * * * *'=>'Every 30 min','0 * * * *'=>'Every hour','0 */6 * * *'=>'Every 6 hours','0 0 * * *'=>'Daily midnight','0 8 * * *'=>'Daily 8am','0 0 * * 0'=>'Weekly','0 0 1 * *'=>'Monthly'] as $val=>$label)
                                            <option value="{{ $val }}" @selected($job->schedule === $val)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <input name="command" type="text" value="{{ $job->command }}" required placeholder="command"
                                           class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                                </div>
                                <div class="flex items-center gap-4">
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" name="enabled" value="1" @checked($job->enabled)
                                               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
                                        <span class="text-xs text-slate-300">Enabled</span>
                                    </label>
                                    <button type="submit"
                                            class="rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                                        Save
                                    </button>
                                    <button type="button" onclick="toggleEdit({{ $job->id }})"
                                            class="text-xs text-slate-400 hover:text-slate-200">
                                        Cancel
                                    </button>
                                </div>
                            </form>
                        </td>
                    </tr>

                    {{-- Output panel --}}
                    @if ($job->last_output)
                    <tr id="output-row-{{ $job->id }}" class="hidden">
                        <td colspan="6" class="px-4 pb-4">
                            <pre class="rounded-lg bg-slate-950 border border-slate-800 p-3 text-xs font-mono text-slate-300 overflow-x-auto max-h-40 overflow-y-auto">{{ $job->last_output }}</pre>
                        </td>
                    </tr>
                    @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Run now output toast --}}
    <div id="run-toast" class="hidden fixed bottom-6 right-6 z-50 w-96 rounded-xl border border-slate-700 bg-slate-900 shadow-2xl p-4 space-y-2">
        <div class="flex items-center justify-between">
            <p class="text-sm font-semibold text-slate-200" id="toast-title">Running…</p>
            <button onclick="document.getElementById('run-toast').classList.add('hidden')" class="text-slate-500 hover:text-slate-300">✕</button>
        </div>
        <pre id="toast-output" class="text-xs font-mono text-slate-400 bg-slate-950 rounded p-2 max-h-36 overflow-y-auto whitespace-pre-wrap"></pre>
    </div>

</div>

<script>
const CSRF = document.querySelector('meta[name=csrf-token]')?.content
         ?? '{{ csrf_token() }}';

function toggleEdit(id) {
    document.getElementById('edit-row-' + id).classList.toggle('hidden');
}

async function runNow(jobId, btn) {
    const toast  = document.getElementById('run-toast');
    const title  = document.getElementById('toast-title');
    const output = document.getElementById('toast-output');
    const orig   = btn.textContent;

    btn.disabled    = true;
    btn.textContent = 'Running…';
    title.textContent  = 'Running…';
    output.textContent = '';
    toast.classList.remove('hidden');

    try {
        const res = await fetch(
            '{{ route('cron-jobs.run-now', [$project, '__ID__']) }}'.replace('__ID__', jobId),
            { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' } }
        );
        const data = await res.json();
        title.textContent  = data.ok ? '✓ Completed successfully' : '✗ Job failed';
        output.textContent = data.output || data.error || '(no output)';
        title.className    = 'text-sm font-semibold ' + (data.ok ? 'text-emerald-400' : 'text-red-400');
        // Reload to update last_run_at / last_status
        setTimeout(() => location.reload(), 3000);
    } catch (e) {
        title.textContent = '✗ Request error';
        output.textContent = e.message;
    }
    btn.disabled    = false;
    btn.textContent = orig;
}

// Custom schedule field toggle
document.getElementById('new-schedule')?.addEventListener('change', function() {
    const custom = document.getElementById('new-schedule-custom');
    if (this.value === 'custom') {
        custom.classList.remove('hidden');
        custom.required = true;
        this.name = '';
        custom.name = 'schedule';
    } else {
        custom.classList.add('hidden');
        custom.required = false;
        custom.name = '';
        this.name = 'schedule';
    }
});
</script>
@endsection
