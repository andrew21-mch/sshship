<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @php
        $sectionTitle = trim((string) $__env->yieldContent('title'));
        $sectionDescription = trim((string) $__env->yieldContent('description'));

        $baseTitle = $sectionTitle !== '' ? $sectionTitle : trim((string) ($title ?? ''));
        $baseDescription = $sectionDescription !== '' ? $sectionDescription : (string) ($description ?? '');

        $pageTitle = trim($baseTitle . ' – ' . config('app.name', 'sshship'), ' –');
        $pageDescription = $baseDescription !== ''
            ? $baseDescription
            : 'sshship — monitor your VPS and deploy from Git, Docker Compose, or uploads.';
        $canonical = $canonical ?? url()->current();
    @endphp

    <title>{{ $pageTitle }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="{{ $pageDescription }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $canonical }}">

    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">

    {{-- Anti-FOUC: keep the page invisible until Vite has injected all CSS.
         DOMContentLoaded fires after module scripts (including Vite's style injection) run.
         The 2 s timeout is a safety net in case something goes wrong. --}}
    <style>html{opacity:0}</style>
    <script>
        (function(){
            var show=function(){document.documentElement.style.cssText='opacity:1;transition:opacity .15s ease'};
            document.addEventListener('DOMContentLoaded',show,{once:true});
            setTimeout(show,2000);
        })();
    </script>

    @vite('resources/js/app.js')
</head>
<body class="h-full bg-slate-950 text-slate-50 antialiased">
@include('partials.stackpilot-toast')
@include('partials.env-banner')
@include('partials.global-loader')

<div class="flex h-full">
    {{-- Sidebar --}}
    @include('partials.sidebar')

    {{-- Main column --}}
    <div class="flex flex-grow flex-col min-w-0 overflow-hidden">
        {{-- Top bar --}}
        @include('partials.topbar')

        {{-- Page content --}}
        <main class="flex-1 overflow-y-auto px-4 py-6 lg:px-8 lg:py-8">
            @include('partials.plan-expiry-banner')

            @if (session('plan_error'))
                <div class="mb-6 flex items-center justify-between gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
                    <div class="flex items-center gap-2">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                        {{ session('plan_error') }}
                    </div>
                    <a href="{{ route('pricing') }}" class="shrink-0 rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-amber-400 transition-colors">
                        Upgrade plan →
                    </a>
                </div>
            @endif

            @if (session('status'))
                <div class="mb-6 flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
                    <svg class="h-4 w-4 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" /></svg>
                    {{ session('status') }}
                </div>
            @endif

            @if (session('webhook_secret'))
                <div class="mb-6 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
                    <p class="font-medium mb-1">Webhook secret (shown once)</p>
                    <code class="block mt-1 bg-slate-950/60 border border-slate-700 rounded px-2 py-1.5 text-xs text-slate-100 break-all select-all">{{ session('webhook_secret') }}</code>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<script>
// ── Notification bell ──────────────────────────────────────────────────────
const NOTIF_FEED_URL     = '{{ route('notifications.feed') }}';
const NOTIF_READ_URL     = '{{ url('/notifications') }}';
const NOTIF_READ_ALL_URL = '{{ route('notifications.readAll') }}';
const NOTIF_CSRF         = document.querySelector('meta[name=csrf-token]')?.content;

function toggleNotifPanel() {
    const p = document.getElementById('notif-panel');
    p.classList.toggle('hidden');
    if (!p.classList.contains('hidden')) {
        document.addEventListener('click', closeOnOutside, { once: true });
    }
}
function closeOnOutside(e) {
    const w = document.getElementById('notif-wrapper');
    if (w && !w.contains(e.target)) {
        document.getElementById('notif-panel')?.classList.add('hidden');
    }
}

function renderNotifications(data) {
    const badge = document.getElementById('notif-badge');
    const list  = document.getElementById('notif-list');
    if (!badge || !list) return;

    if (data.unread > 0) {
        badge.textContent = data.unread > 99 ? '99+' : data.unread;
        badge.classList.remove('hidden');
        badge.classList.add('inline-flex');
    } else {
        badge.classList.add('hidden');
        badge.classList.remove('inline-flex');
    }

    if (!data.notifications?.length) {
        list.innerHTML = '<li class="px-4 py-6 text-center text-xs text-slate-500">No notifications yet.</li>';
        return;
    }

    const typeIcon = {
        'deploy.success': '<span class="h-2 w-2 rounded-full bg-emerald-400 mt-1.5 shrink-0"></span>',
        'deploy.failed':  '<span class="h-2 w-2 rounded-full bg-red-400 mt-1.5 shrink-0"></span>',
        'alert':          '<span class="h-2 w-2 rounded-full bg-amber-400 mt-1.5 shrink-0"></span>',
    };

    list.innerHTML = data.notifications.map(n => `
        <li class="px-4 py-3 flex items-start gap-2.5 cursor-pointer hover:bg-slate-800/40 transition-colors ${n.read ? 'opacity-60' : ''}"
            onclick="markRead(${n.id}, '${n.link || ''}')">
            ${typeIcon[n.type] || '<span class="h-2 w-2 rounded-full bg-slate-500 mt-1.5 shrink-0"></span>'}
            <div class="flex-1 min-w-0">
                <p class="text-xs font-medium text-slate-200 truncate">${n.title}</p>
                ${n.body ? `<p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">${n.body}</p>` : ''}
                <p class="text-[10px] text-slate-600 mt-1">${n.time}</p>
            </div>
        </li>`).join('');
}

async function markRead(id, link) {
    await fetch(`${NOTIF_READ_URL}/${id}/read`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': NOTIF_CSRF }
    });
    if (link) window.location.href = link;
    else document.getElementById('notif-panel')?.classList.add('hidden');
}

async function markAllRead() {
    await fetch(NOTIF_READ_ALL_URL, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': NOTIF_CSRF }
    });
    document.querySelectorAll('#notif-list li').forEach(li => li.classList.add('opacity-60'));
    const badge = document.getElementById('notif-badge');
    if (badge) { badge.classList.add('hidden'); badge.classList.remove('inline-flex'); }
}

// Poll for notifications every 30 s — plain fetch, no persistent connection
async function pollNotifications() {
    try {
        const res = await fetch(NOTIF_FEED_URL, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        });
        if (res.ok) renderNotifications(await res.json());
    } catch (_) {}
}
pollNotifications();
setInterval(pollNotifications, 30000);
</script>
</body>
</html>
