@extends('layouts.app')

@section('title', 'Servers')
@section('description', 'Manage the VPS servers connected to your sshship account.')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Servers</span>
@endsection

@section('topbar-actions')
    @if($canAddServer ?? true)
    <a href="{{ route('servers.create') }}"
       class="btn-primary-sm">
        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
        Add server
    </a>
    @endif
@endsection

@section('content')
<div class="w-full space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Servers</h1>
        <p class="mt-1 text-sm text-slate-400">
            Your connected VPS servers. SSH keys are encrypted at rest.
            <a href="{{ route('vps') }}" class="text-emerald-400/90 hover:text-emerald-300">Need a VPS? Compare providers →</a>
        </p>
    </div>

    @if(($serverGroups ?? collect())->isNotEmpty() || ($canManageGroups ?? false))
        <div class="-mx-4 flex items-center gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0 [&>a]:shrink-0">
            <a href="{{ route('servers.index') }}"
               class="rounded-lg border px-2.5 py-1 text-[11px] transition-colors {{ empty($groupFilter) ? 'border-sky-500/40 bg-sky-500/10 text-sky-300' : 'border-slate-700 text-slate-400 hover:border-slate-500 hover:text-slate-200' }}">
                All
            </a>
            <a href="{{ route('servers.index', ['group' => 'none']) }}"
               class="rounded-lg border px-2.5 py-1 text-[11px] transition-colors {{ ($groupFilter ?? null) === 'none' ? 'border-sky-500/40 bg-sky-500/10 text-sky-300' : 'border-slate-700 text-slate-400 hover:border-slate-500 hover:text-slate-200' }}">
                Ungrouped
            </a>
            @foreach($serverGroups as $group)
                <a href="{{ route('servers.index', ['group' => $group->id]) }}"
                   class="rounded-lg border px-2.5 py-1 text-[11px] transition-colors {{ (string) ($groupFilter ?? '') === (string) $group->id ? 'border-sky-500/40 bg-sky-500/10 text-sky-300' : 'border-slate-700 text-slate-400 hover:border-slate-500 hover:text-slate-200' }}">
                    {{ $group->name }}
                    <span class="text-slate-600">{{ $group->servers_count }}</span>
                </a>
            @endforeach
        </div>
    @endif

    @if($canManageGroups ?? false)
        <details class="rounded-xl border border-slate-800 bg-slate-900/40 px-4 py-3">
            <summary class="cursor-pointer text-xs font-medium text-slate-300 select-none">Manage groups</summary>
            <div class="mt-3 space-y-3">
                <form method="POST" action="{{ route('server-groups.store') }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div class="min-w-[12rem] flex-1 space-y-1">
                        <label for="new_group_name" class="block text-[11px] text-slate-500">New group</label>
                        <input id="new_group_name" name="name" type="text" required maxlength="80"
                               placeholder="e.g. Production"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
                    </div>
                    <button type="submit" class="rounded-lg border border-slate-700 px-3 py-1.5 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                        Create
                    </button>
                </form>
                @error('name')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror

                @forelse($serverGroups as $group)
                    <div class="space-y-3 border-t border-slate-800/80 pt-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <form method="POST" action="{{ route('server-groups.update', $group) }}" class="flex flex-wrap items-center gap-2 flex-1 min-w-[14rem]">
                                @csrf
                                @method('PUT')
                                <input name="name" type="text" value="{{ old('name', $group->name) }}" required maxlength="80"
                                       class="min-w-[10rem] flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
                                <button type="submit" class="rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-400 hover:text-slate-200 transition-colors">
                                    Rename
                                </button>
                            </form>
                            <form method="POST" action="{{ route('server-groups.destroy', $group) }}"
                                  onsubmit="return confirm('Delete group {{ $group->name }}? Servers stay; they become ungrouped.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg border border-red-500/30 px-2.5 py-1 text-[11px] text-red-400 hover:border-red-500/60 transition-colors">
                                    Delete
                                </button>
                            </form>
                        </div>

                        <details class="rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5" @if($group->alerts_override || $errors->has('alert_email') || $errors->has('alert_slack_webhook') || $errors->has('alert_discord_webhook')) open @endif>
                            <summary class="cursor-pointer text-[11px] font-medium text-slate-300 select-none">
                                Notifications
                                @if($group->alerts_override)
                                    <span class="ml-1 text-sky-400/90">custom</span>
                                @else
                                    <span class="ml-1 text-slate-600">account defaults</span>
                                @endif
                            </summary>
                            <form method="POST" action="{{ route('server-groups.update', $group) }}" class="mt-3 space-y-3">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="name" value="{{ $group->name }}">
                                <input type="hidden" name="alerts_settings_present" value="1">

                                <label class="flex items-start gap-2 cursor-pointer">
                                    <input type="checkbox" name="alerts_override" value="1"
                                           @checked(old('alerts_override', $group->alerts_override))
                                           class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500"
                                           onchange="this.form.querySelector('[data-group-alerts]').classList.toggle('hidden', !this.checked)">
                                    <span>
                                        <span class="block text-xs text-slate-200">Use custom channels for this group</span>
                                        <span class="block text-[11px] text-slate-500 mt-0.5">When off, servers in this group use Monitoring account delivery.</span>
                                    </span>
                                </label>

                                <div data-group-alerts class="space-y-3 {{ old('alerts_override', $group->alerts_override) ? '' : 'hidden' }}">
                                    <div class="grid gap-2 sm:grid-cols-3">
                                        <label class="flex items-center gap-2 text-[11px] text-slate-300">
                                            <input type="checkbox" name="alert_channel_email" value="1"
                                                   @checked(old('alert_channel_email', $group->alert_channel_email ?? true))
                                                   class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500">
                                            Email
                                        </label>
                                        <label class="flex items-center gap-2 text-[11px] text-slate-300">
                                            <input type="checkbox" name="alert_channel_slack" value="1"
                                                   @checked(old('alert_channel_slack', $group->alert_channel_slack ?? false))
                                                   class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500">
                                            Slack
                                        </label>
                                        <label class="flex items-center gap-2 text-[11px] text-slate-300">
                                            <input type="checkbox" name="alert_channel_discord" value="1"
                                                   @checked(old('alert_channel_discord', $group->alert_channel_discord ?? false))
                                                   class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500">
                                            Discord
                                        </label>
                                    </div>
                                    <div class="grid gap-2 sm:grid-cols-1">
                                        <div class="space-y-1">
                                            <label class="block text-[11px] text-slate-500">Alert email</label>
                                            <input name="alert_email" type="email"
                                                   value="{{ old('alert_email', $group->alert_email) }}"
                                                   placeholder="Leave blank to use account email"
                                                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
                                        </div>
                                        <div class="space-y-1">
                                            <label class="block text-[11px] text-slate-500">Slack webhook</label>
                                            <input name="alert_slack_webhook" type="url"
                                                   value="{{ old('alert_slack_webhook', $group->alert_slack_webhook) }}"
                                                   placeholder="https://hooks.slack.com/services/…"
                                                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500 font-mono">
                                        </div>
                                        <div class="space-y-1">
                                            <label class="block text-[11px] text-slate-500">Discord webhook</label>
                                            <input name="alert_discord_webhook" type="url"
                                                   value="{{ old('alert_discord_webhook', $group->alert_discord_webhook) }}"
                                                   placeholder="https://discord.com/api/webhooks/…"
                                                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500 font-mono">
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" class="rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                                    Save notifications
                                </button>
                            </form>
                        </details>
                    </div>
                @empty
                    <p class="text-[11px] text-slate-600">No groups yet. Create one above, or type a name when adding a server.</p>
                @endforelse
            </div>
        </details>
    @endif

    @if ($servers->isEmpty())
        @include('partials.empty-state', [
            'title' => empty($groupFilter) ? 'No servers yet' : 'No servers in this group',
            'description' => empty($groupFilter)
                ? 'Connect a Linux VPS over SSH. Keys stay encrypted at rest.'
                : 'Try another group filter, or pick a group in the list.',
            'icon' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01',
            'ctaHref' => empty($groupFilter)
                ? (($canAddServer ?? true) ? route('servers.create') : route('servers.index'))
                : route('servers.index'),
            'ctaLabel' => empty($groupFilter)
                ? (($canAddServer ?? true) ? 'Connect your first VPS' : 'No permission to add servers')
                : 'Show all servers',
            'secondaryHref' => empty($groupFilter) ? route('vps') : null,
            'secondaryLabel' => empty($groupFilter) ? 'Compare VPS providers →' : null,
        ])
    @else
        {{-- Phones: one card per server --}}
        <ul class="space-y-3 md:hidden">
            @foreach ($servers as $server)
                @php
                    $label = ($providerDetector ?? app(\App\Services\ServerProviderDetector::class))->label($server->provider);
                @endphp
                <li class="rounded-xl border border-slate-800 bg-slate-900/60 p-4">
                    <a href="{{ route('servers.show', $server) }}" class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-slate-100">{{ $server->name }}</p>
                            <p class="mt-0.5 truncate font-mono text-xs text-slate-400">{{ $server->ssh_user }}&#64;{{ $server->host }}<span class="text-slate-600">:{{ $server->port }}</span></p>
                        </div>
                        <svg class="mt-1 h-4 w-4 shrink-0 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
                    </a>
                    <div class="mt-2 flex flex-wrap gap-1.5 text-[11px]">
                        <span class="rounded-md border border-slate-800 bg-slate-950/50 px-2 py-0.5 text-slate-400">{{ $server->provider ? $label : 'Unknown provider' }}</span>
                        @if($server->group)
                            <span class="rounded-md border border-sky-500/20 bg-sky-500/5 px-2 py-0.5 text-sky-300/90">{{ $server->group->name }}</span>
                        @endif
                    </div>
                    @if($canManageGroups ?? false)
                        <form method="POST" action="{{ route('servers.group', $server) }}" class="mt-3">
                            @csrf
                            @method('PUT')
                            <label class="sr-only" for="group-m-{{ $server->id }}">Group</label>
                            <select id="group-m-{{ $server->id }}" name="server_group_id" onchange="this.form.submit()"
                                    class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 outline-none focus:border-slate-500">
                                <option value="" @selected(! $server->server_group_id)>Ungrouped</option>
                                @foreach($serverGroups as $group)
                                    <option value="{{ $group->id }}" @selected((int) $server->server_group_id === (int) $group->id)>{{ $group->name }}</option>
                                @endforeach
                            </select>
                        </form>
                    @endif
                    <div class="mt-3 grid grid-cols-3 gap-2">
                        <button type="button" data-test-ssh="{{ $server->public_id }}"
                                class="rounded-lg border border-slate-700 px-2 py-2 text-xs text-slate-300 hover:border-emerald-500/50 hover:text-emerald-300 transition-colors">
                            Test SSH
                        </button>
                        <a href="{{ route('servers.edit', $server) }}"
                           class="rounded-lg border border-slate-700 px-2 py-2 text-center text-xs text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                            Edit
                        </a>
                        <form method="POST" action="{{ route('servers.destroy', $server) }}"
                              onsubmit="return confirm('Delete this server? Projects targeting it will stop working.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="w-full rounded-lg border border-red-500/30 px-2 py-2 text-xs text-red-400 hover:border-red-500/60 hover:text-red-300 transition-colors">
                                Delete
                            </button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>

        {{-- Tablet & desktop: table --}}
        <div class="hidden md:block rounded-xl border border-slate-800 bg-slate-900/60 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-800 text-xs text-slate-500">
                        <th class="px-5 py-3 text-left font-medium">Name</th>
                        <th class="px-5 py-3 text-left font-medium">Provider</th>
                        <th class="px-5 py-3 text-left font-medium">Group</th>
                        <th class="px-5 py-3 text-left font-medium">Host</th>
                        <th class="px-5 py-3 text-left font-medium">User</th>
                        <th class="px-5 py-3 text-left font-medium">Port</th>
                        <th class="px-5 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                @foreach ($servers as $server)
                    <tr class="hover:bg-slate-800/30 transition-colors">
                        <td class="px-5 py-3 font-medium text-xs">
                            <a href="{{ route('servers.show', $server) }}" class="text-slate-100 hover:text-emerald-300 transition-colors">
                                {{ $server->name }}
                            </a>
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-400">
                            @php
                                $label = ($providerDetector ?? app(\App\Services\ServerProviderDetector::class))->label($server->provider);
                            @endphp
                            @if($server->provider)
                                <span class="text-slate-300">{{ $label }}</span>
                                @if($server->provider_source === 'detected')
                                    <span class="text-slate-600" title="Auto-detected from host">· auto</span>
                                @endif
                            @else
                                <span class="text-slate-600">Unknown</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-400">
                            @if($canManageGroups ?? false)
                                <form method="POST" action="{{ route('servers.group', $server) }}" class="min-w-[8.5rem]">
                                    @csrf
                                    @method('PUT')
                                    <select name="server_group_id"
                                            onchange="this.form.submit()"
                                            class="w-full max-w-[11rem] rounded-lg border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200 outline-none focus:border-slate-500"
                                            title="Move to group">
                                        <option value="" @selected(! $server->server_group_id)>Ungrouped</option>
                                        @foreach($serverGroups as $group)
                                            <option value="{{ $group->id }}" @selected((int) $server->server_group_id === (int) $group->id)>
                                                {{ $group->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </form>
                            @else
                                {{ $server->group?->name ?? '—' }}
                            @endif
                        </td>
                        <td class="px-5 py-3 font-mono text-xs text-slate-300">{{ $server->host }}</td>
                        <td class="px-5 py-3 font-mono text-xs text-slate-400">{{ $server->ssh_user }}</td>
                        <td class="px-5 py-3 text-xs text-slate-400">{{ $server->port }}</td>
                        <td class="px-5 py-3">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('servers.show', $server) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                                    View
                                </a>
                                <button type="button"
                                        data-test-ssh="{{ $server->public_id }}"
                                        class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-emerald-500/50 hover:text-emerald-300 transition-colors">
                                    Test SSH
                                </button>
                                <a href="{{ route('servers.edit', $server) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                                    Edit
                                </a>
                                <form method="POST" action="{{ route('servers.destroy', $server) }}"
                                      onsubmit="return confirm('Delete this server? Projects targeting it will stop working.');">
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

        <div>{{ $servers->links() }}</div>
    @endif
</div>
@endsection
