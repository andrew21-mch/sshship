@extends('layouts.app')
@section('title', 'Previews — '.$project->name)

@section('breadcrumb')
    <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Projects</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-500 hover:text-slate-300 truncate">{{ $project->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">Previews</span>
@endsection

@php
    $field = 'w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition';
    $mono = $field.' font-mono text-xs';
    $pill = [
        'queued'     => 'border-slate-600 bg-slate-800 text-slate-300',
        'deploying'  => 'border-sky-500/30 bg-sky-500/10 text-sky-300',
        'ready'      => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300',
        'failed'     => 'border-red-500/30 bg-red-500/10 text-red-300',
        'destroying' => 'border-amber-500/30 bg-amber-500/10 text-amber-300',
        'destroyed'  => 'border-slate-700 bg-slate-900 text-slate-500',
    ];
    $max = $limits->maxPreviews();
    $domain = old('preview_domain', $project->preview_domain);
    $exampleHost = 'pr-42.'.($domain ?: 'preview.example.com');
    $serverHost = $project->server?->host;
    $isGitlab = str_contains(strtolower((string) $project->repo_url), 'gitlab');
@endphp

@section('content')
<div class="w-full space-y-6">

    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold text-slate-50">Pull request previews</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-400">
                Every pull request gets its own live copy at <code class="text-slate-300">{{ $exampleHost }}</code>,
                on your server, with a link posted on the pull request. It's removed when the pull request is closed.
            </p>
        </div>
        <span class="shrink-0 self-start rounded-md border border-slate-700 bg-slate-900 px-2.5 py-1 text-xs text-slate-400">
            {{ $active->count() }} / {{ $max }} running · {{ $limits->planLabel() }} plan
        </span>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">{{ session('status') }}</div>
    @endif
    @if ($errors->has('preview'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ $errors->first('preview') }}</div>
    @endif
    @if ($unavailable && $project->previews_enabled)
        <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">{{ $unavailable }}</div>
    @endif

    {{-- Running previews --}}
    <section class="rounded-xl border border-slate-800 bg-slate-900/60">
        <h2 class="border-b border-slate-800 px-4 py-3 text-xs font-semibold uppercase tracking-wider text-slate-400 sm:px-6">Running</h2>
        @forelse ($active as $preview)
            <div class="flex flex-col gap-3 border-b border-slate-800/70 px-4 py-4 last:border-0 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded border px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide {{ $pill[$preview->status] ?? $pill['queued'] }}">{{ $preview->status }}</span>
                        @if ($preview->pr_url)
                            <a href="{{ $preview->pr_url }}" target="_blank" rel="noopener" class="text-sm font-medium text-slate-100 hover:text-sky-300">#{{ $preview->pr_number }} {{ $preview->title }}</a>
                        @else
                            <span class="text-sm font-medium text-slate-100">#{{ $preview->pr_number }} {{ $preview->title }}</span>
                        @endif
                    </div>
                    <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                        <span class="font-mono">{{ $preview->branch }}</span>
                        @if ($preview->head_sha)<span class="font-mono">{{ substr($preview->head_sha, 0, 7) }}</span>@endif
                        @if ($preview->author)<span>by {{ $preview->author }}</span>@endif
                        <span>port {{ $preview->port ?? '—' }}</span>
                        <span>updated {{ ($preview->last_activity_at ?? $preview->updated_at)?->diffForHumans() }}</span>
                    </p>
                    @if ($preview->error_message)
                        <p class="text-xs text-red-300/90 break-words">{{ \Illuminate\Support\Str::limit($preview->error_message, 300) }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($preview->status === 'ready' && $preview->url())
                        <a href="{{ $preview->url() }}" target="_blank" rel="noopener" class="btn-primary !py-1.5 !text-xs">Open preview</a>
                    @endif
                    @if ($preview->last_deployment_id)
                        <a href="{{ route('deployments.show', [$project->id, $preview->last_deployment_id]) }}" class="btn-secondary !py-1.5 !text-xs">Logs</a>
                    @endif
                    @if ($preview->status !== 'destroying')
                        <form method="POST" action="{{ route('previews.redeploy', [$project, $preview]) }}">
                            @csrf
                            <button class="btn-secondary !py-1.5 !text-xs">Redeploy</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('previews.destroy', [$project, $preview]) }}"
                          onsubmit="return confirm('Remove preview #{{ $preview->pr_number }}? Its folder, vhost and certificate are deleted from the server.')">
                        @csrf @method('DELETE')
                        <button class="rounded-lg border border-red-500/30 px-3 py-1.5 text-xs font-medium text-red-300 hover:bg-red-500/10">
                            {{ $preview->status === 'destroying' ? 'Retry removal' : 'Remove' }}
                        </button>
                    </form>
                </div>
            </div>
        @empty
            <p class="px-4 py-8 text-center text-sm text-slate-500 sm:px-6">
                No previews running. Open a pull request on <span class="font-mono text-slate-400">{{ $project->repo_url ?: 'your repository' }}</span> once setup is complete.
            </p>
        @endforelse
    </section>

    {{-- One-time setup --}}
    <section class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 sm:p-6">
        <h2 class="mb-4 text-xs font-semibold uppercase tracking-wider text-slate-400">One-time setup</h2>
        <ol class="space-y-4 text-sm text-slate-300">
            <li class="flex gap-3">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs text-slate-400">1</span>
                <div class="min-w-0">
                    <p>Add a wildcard DNS record pointing at this project's server:</p>
                    <code class="mt-1.5 block overflow-x-auto rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200">*.{{ $domain ?: 'preview.example.com' }} &nbsp;A&nbsp; {{ $serverHost ?: 'your-server-ip' }}</code>
                </div>
            </li>
            <li class="flex gap-3">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs text-slate-400">2</span>
                <div class="min-w-0">
                    @if ($isGitlab)
                        <p>In the project's GitLab webhook, also tick <strong>Merge request events</strong>.</p>
                    @else
                        <p>In the project's GitHub webhook, choose <strong>Let me select individual events</strong> and tick <strong>Pushes</strong> and <strong>Pull requests</strong>.</p>
                    @endif
                    <p class="mt-1 text-xs text-slate-500">Webhook URL and secret are on the <a href="{{ route('projects.show', $project) }}#webhook" class="text-sky-400 hover:text-sky-300">project page</a>. Pull requests from forks are never deployed.</p>
                </div>
            </li>
            <li class="flex gap-3">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs text-slate-400">3</span>
                <div class="min-w-0">
                    <p>Optional: a Git HTTPS token on the project lets sshship post the preview link on the pull request.</p>
                    <p class="mt-1 text-xs {{ $project->git_http_token ? 'text-emerald-400' : 'text-slate-500' }}">
                        {{ $project->git_http_token ? 'Token set — comments are on.' : 'No token set — previews still deploy, links show here only.' }}
                    </p>
                </div>
            </li>
        </ol>
    </section>

    {{-- Settings --}}
    <section class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 sm:p-6">
        <h2 class="mb-4 text-xs font-semibold uppercase tracking-wider text-slate-400">Settings</h2>
        <form method="POST" action="{{ route('previews.settings', $project) }}" class="space-y-5">
            @csrf @method('PUT')

            <label class="flex items-start gap-3">
                <input type="hidden" name="previews_enabled" value="0">
                <input type="checkbox" name="previews_enabled" value="1" class="mt-0.5 rounded border-slate-600 bg-slate-950"
                       @checked(old('previews_enabled', $project->previews_enabled))>
                <span class="text-sm text-slate-200">Deploy a preview for every pull request</span>
            </label>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Preview domain</label>
                    <input name="preview_domain" type="text" value="{{ $domain }}" placeholder="preview.example.com" class="{{ $field }}">
                    <p class="text-[11px] text-slate-500">PR #42 is served at <span class="font-mono">{{ $exampleHost }}</span>.</p>
                    @error('preview_domain')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Remove previews idle for (days)</label>
                    <input name="preview_ttl_days" type="number" min="1" max="90" value="{{ old('preview_ttl_days', $project->preview_ttl_days ?? 7) }}" class="{{ $field }}">
                    @error('preview_ttl_days')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>

            <label class="flex items-start gap-3">
                <input type="hidden" name="preview_https" value="0">
                <input type="checkbox" name="preview_https" value="1" class="mt-0.5 rounded border-slate-600 bg-slate-950"
                       @checked(old('preview_https', $project->preview_https))>
                <span class="text-sm text-slate-200">HTTPS with Let's Encrypt <span class="text-slate-500">(uses the project's SSL email)</span></span>
            </label>

            <div class="space-y-3 rounded-lg border border-amber-500/20 bg-amber-500/5 p-4">
                <p class="text-xs text-amber-200/90">
                    <strong>Previews run unreviewed code.</strong> By default they do <em>not</em> get production
                    environment variables, so a preview can't write to your production database by accident.
                    Give previews their own values below.
                </p>
                <label class="flex items-start gap-3">
                    <input type="hidden" name="preview_inherit_env" value="0">
                    <input type="checkbox" name="preview_inherit_env" value="1" class="mt-0.5 rounded border-slate-600 bg-slate-950"
                           @checked(old('preview_inherit_env', $project->preview_inherit_env))>
                    <span class="text-sm text-slate-200">Start from the production env vars, then apply the overrides below</span>
                </label>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Preview env vars <span class="text-slate-600">(KEY=value per line, stored encrypted)</span></label>
                    <textarea name="preview_env" rows="5" spellcheck="false" placeholder="DB_DATABASE=myapp_preview&#10;MAIL_MAILER=log" class="{{ $mono }}">{{ old('preview_env', $project->preview_env) }}</textarea>
                    <p class="text-[11px] text-slate-500">Always set for you: <span class="font-mono">PORT, APP_URL, PREVIEW=true, PREVIEW_NAME, PREVIEW_URL, PREVIEW_PR_NUMBER, COMPOSE_PROJECT_NAME</span>.</p>
                </div>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">Build commands <span class="text-slate-600">(one per line; blank = same as production)</span></label>
                <textarea name="preview_build_commands" rows="4" spellcheck="false" placeholder="{{ implode("\n", $project->build_commands ?? ['npm ci', 'npm run build']) }}" class="{{ $mono }}">{{ old('preview_build_commands', implode("\n", $project->preview_build_commands ?? [])) }}</textarea>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Start command <span class="text-slate-600">(apps that listen on $PORT)</span></label>
                    <textarea name="preview_start_command" rows="2" spellcheck="false" placeholder='pm2 startOrRestart ecosystem.config.js --name "$PREVIEW_NAME"' class="{{ $mono }}">{{ old('preview_start_command', $project->preview_start_command) }}</textarea>
                    <p class="text-[11px] text-slate-500">Blank = static site served from the preview folder. The production restart command is never run for previews.</p>
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Stop command <span class="text-slate-600">(run on removal)</span></label>
                    <textarea name="preview_stop_command" rows="2" spellcheck="false" placeholder='pm2 delete "$PREVIEW_NAME"' class="{{ $mono }}">{{ old('preview_stop_command', $project->preview_stop_command) }}</textarea>
                    @if ($project->deployment_type === 'docker')
                        <p class="text-[11px] text-slate-500">Docker projects: <span class="font-mono">docker compose down</span> runs automatically. Publish your app on <span class="font-mono">${PORT}</span> in the compose file.</p>
                    @endif
                </div>
            </div>

            <details class="rounded-lg border border-slate-800 bg-slate-950/40 p-4" @if(old('preview_nginx_template', $project->preview_nginx_template)) open @endif>
                <summary class="cursor-pointer text-xs font-medium text-slate-300">Custom NGINX template (advanced)</summary>
                <div class="mt-3 space-y-1.5">
                    <p class="text-[11px] text-slate-500">Placeholders: <span class="font-mono">@{{host}} @{{root}} @{{port}} @{{name}}</span>. Blank uses the default below. Don't declare <span class="font-mono">map</span> blocks here.</p>
                    <textarea name="preview_nginx_template" rows="10" spellcheck="false" placeholder="{{ $defaultTemplate }}" class="{{ $mono }}">{{ old('preview_nginx_template', $project->preview_nginx_template) }}</textarea>
                    @error('preview_nginx_template')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </details>

            @if ($previewsRoot)
                <p class="text-[11px] text-slate-500">Preview folders live in <span class="font-mono text-slate-400">{{ $previewsRoot }}/</span>, next to production — never inside it.</p>
            @endif

            <div class="flex justify-end">
                <button type="submit" class="btn-primary">Save settings</button>
            </div>
        </form>
    </section>

    @if ($recent->isNotEmpty())
        <section class="rounded-xl border border-slate-800 bg-slate-900/40">
            <h2 class="border-b border-slate-800 px-4 py-3 text-xs font-semibold uppercase tracking-wider text-slate-500 sm:px-6">Recently removed</h2>
            <ul class="divide-y divide-slate-800/70">
                @foreach ($recent as $preview)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-xs text-slate-500 sm:px-6">
                        <span class="min-w-0 truncate">#{{ $preview->pr_number }} {{ $preview->title }} <span class="font-mono">· {{ $preview->branch }}</span></span>
                        <span>{{ $preview->destroyed_at?->diffForHumans() }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
