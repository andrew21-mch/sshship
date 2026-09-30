@extends('layouts.app')
@section('title', $team->name)

@section('breadcrumb')
    <a href="{{ route('teams.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Teams</a>
    <span class="text-slate-600 mx-1">/</span>
    <span class="text-sm text-slate-300">{{ $team->name }}</span>
@endsection

@section('content')
<div class="w-full space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">{{ $team->name }}</h1>
            <p class="mt-1 text-xs text-slate-500">Slug: <code>{{ $team->slug }}</code> · Your role: <span class="font-medium text-slate-300">{{ $myRole }}</span></p>
        </div>
        @if (auth()->user()->current_team_id !== $team->id)
            <form method="POST" action="{{ route('teams.switch', $team) }}">
                @csrf
                <button type="submit" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-800 transition-colors">Switch to this team</button>
            </form>
        @else
            <span class="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[11px] font-medium text-emerald-300">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>Active
            </span>
        @endif
    </div>

    {{-- Plan --}}
    @php
        $planColors = [
            'free'     => 'text-slate-300 bg-slate-800/60 border-slate-700',
            'starter'  => 'text-blue-300 bg-blue-500/10 border-blue-500/30',
            'pro'      => 'text-emerald-300 bg-emerald-500/10 border-emerald-500/30',
            'business' => 'text-purple-300 bg-purple-500/10 border-purple-500/30',
        ];
        $tp = $teamLimits->plan();
        $pc = $planColors[$tp] ?? $planColors['free'];
    @endphp
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-3">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Workspace plan</h2>
                <p class="mt-0.5 text-xs text-slate-500">Plans and limits apply to the active workspace.</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="rounded border {{ $pc }} px-2.5 py-1 text-xs font-bold uppercase tracking-wider">
                    {{ ucfirst($tp) }}
                </span>
                @if ($myRole === 'owner')
                    <a href="{{ route('billing.index', ['team' => $team->id]) }}"
                       class="text-xs text-emerald-400 hover:text-emerald-300 transition-colors">
                        Manage billing →
                    </a>
                @else
                    <a href="{{ route('pricing') }}" class="text-xs text-emerald-400 hover:text-emerald-300 transition-colors">
                        Pricing →
                    </a>
                @endif
            </div>
        </div>
        @if ($team->plan_expires_at)
            <p class="text-xs text-slate-500">
                Current period ends: <span class="text-slate-300">{{ $team->plan_expires_at->toDayDateTimeString() }}</span>
            </p>
        @endif
    </div>

    @if (in_array($myRole, ['owner','admin']))
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
        <h2 class="text-sm font-semibold text-slate-200">Workspace settings</h2>
        <form method="POST" action="{{ route('teams.update', $team) }}" class="space-y-4 max-w-xl">
            @csrf
            @method('PUT')
            <div class="space-y-1.5">
                <label for="team-name" class="block text-xs font-medium text-slate-300">Name</label>
                <input id="team-name" name="name" type="text" value="{{ old('name', $team->name) }}" required
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition @error('name') border-red-500/50 @enderror">
                @error('name')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-1.5">
                <label for="team-slug" class="block text-xs font-medium text-slate-300">URL slug</label>
                <p class="text-[11px] text-slate-500">Lowercase letters, numbers, and hyphens only. Must be unique.</p>
                <input id="team-slug" name="slug" type="text" value="{{ old('slug', $team->slug) }}" required
                       pattern="[a-z0-9]+(?:-[a-z0-9]+)*"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition font-mono @error('slug') border-red-500/50 @enderror">
                @error('slug')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit"
                    class="btn-primary">
                Save workspace
            </button>
            </form>
        </div>
    @endif

    @if (in_array($myRole, ['owner','admin']))
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 flex items-center justify-between gap-4">
        <div>
            <h2 class="text-sm font-semibold text-slate-200">Enterprise SSO</h2>
            <p class="mt-0.5 text-xs text-slate-500">OIDC single sign-on, SSO-only login, and enforced 2FA. Business plan.</p>
        </div>
        <a href="{{ route('teams.sso.edit', $team) }}"
           class="shrink-0 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
            Configure SSO in Observatory →
        </a>
    </div>
    @endif

    {{-- Members --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-200">Members</h2>
        </div>
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-slate-800 text-xs text-slate-500 uppercase tracking-wider">
                    <th class="px-4 py-3 text-left">Name</th>
                    <th class="px-4 py-3 text-left">Email</th>
                    <th class="px-4 py-3 text-left">Role</th>
                    <th class="px-4 py-3 text-left">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/60">
                @foreach ($team->members as $member)
                    <tr class="hover:bg-slate-800/30 transition-colors">
                        <td class="px-4 py-3 text-slate-200">{{ $member->user?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-slate-400 text-xs">{{ $member->user?->email ?? $member->invite_email }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full border border-slate-700 px-2 py-0.5 text-[11px] font-medium text-slate-300">{{ $member->role }}</span>
                        </td>
                        <td class="px-4 py-3">
                            @if ($member->isPending())
                                <span class="text-xs text-amber-400">Pending invite</span>
                            @else
                                <span class="text-xs text-emerald-400">Active</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if (in_array($myRole, ['owner','admin']) && $member->role !== 'owner')
                                <button type="button"
                                        onclick="removeMember({{ $member->id }})"
                                        class="text-xs text-red-400 hover:text-red-300 transition-colors">Remove</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Invite --}}
    @if (in_array($myRole, ['owner','admin']))
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
        <h2 class="text-sm font-semibold text-slate-200">Invite member</h2>
        <div id="invite-msg" class="hidden rounded-lg border px-3 py-2 text-xs space-y-2"></div>
        <div class="flex gap-3 items-end">
            <div class="flex-1 space-y-1.5">
                <label class="block text-xs font-medium text-slate-300">Email</label>
                <input id="invite-email" type="email" placeholder="colleague@example.com"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
            </div>
            <div class="w-36 space-y-1.5">
                <label class="block text-xs font-medium text-slate-300">Role</label>
                <select id="invite-role"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                    <option value="developer">Developer</option>
                    <option value="admin">Admin</option>
                    <option value="viewer">Viewer</option>
                </select>
            </div>
            <button type="button" onclick="sendInvite()"
                    class="btn-primary">
                Send invite
            </button>
        </div>
    </div>
    @endif
</div>

<script>
async function sendInvite() {
    const email = document.getElementById('invite-email').value.trim();
    const role  = document.getElementById('invite-role').value;
    const msg   = document.getElementById('invite-msg');
    if (!email) return;
    const res  = await fetch('{{ route('teams.invite-member', $team) }}', {
        method: 'POST',
        headers: {'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'},
        body: JSON.stringify({email, role}),
    });
    const data = await res.json();
    const mailOk = data.mail_sent !== false;
    msg.className = 'rounded-lg border px-3 py-2 text-xs ' +
        (res.ok && mailOk ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300' :
            res.ok && !mailOk ? 'border-amber-500/30 bg-amber-500/10 text-amber-200' :
            'border-red-500/30 bg-red-500/10 text-red-300');
    msg.innerHTML = '';
    const p = document.createElement('p');
    p.textContent = data.message ?? data.error ?? 'Error';
    msg.appendChild(p);
    if (data.invite_url) {
        const wrap = document.createElement('div');
        wrap.className = 'flex flex-col sm:flex-row gap-2 items-stretch sm:items-center';
        const inp = document.createElement('input');
        inp.type = 'text';
        inp.readOnly = true;
        inp.value = data.invite_url;
        inp.className = 'flex-1 text-[11px] font-mono bg-slate-950 border border-slate-700 rounded px-2 py-1.5 text-slate-300';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = 'Copy link';
        btn.className = 'shrink-0 rounded border border-slate-600 px-2 py-1 text-[11px] text-slate-300 hover:bg-slate-800';
        btn.addEventListener('click', () => {
            navigator.clipboard.writeText(data.invite_url);
            btn.textContent = 'Copied';
            setTimeout(() => { btn.textContent = 'Copy link'; }, 2000);
        });
        wrap.appendChild(inp);
        wrap.appendChild(btn);
        msg.appendChild(wrap);
    }
    msg.classList.remove('hidden');
}

async function removeMember(id) {
    if (!confirm('Remove this member?')) return;
    const res = await fetch(`/teams/{{ $team->id }}/members/${id}`, {
        method: 'DELETE',
        headers: {'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'},
    });
    if (res.ok) location.reload();
}
</script>
@endsection
