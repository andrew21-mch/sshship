@extends('layouts.app')
@section('title', $title)

@section('breadcrumb')
    @if (($scope ?? 'project') === 'server')
        <a href="{{ route('servers.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Servers</a>
        <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
        <a href="{{ route('servers.show', $server) }}" class="text-sm text-slate-500 hover:text-slate-300">{{ $server->name }}</a>
    @else
        <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Projects</a>
        <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
        <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-500 hover:text-slate-300">{{ $project->name }}</a>
    @endif
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">DB Backups</span>
@endsection

@section('content')
@php
    $backupRoutes = $backupRoutes ?? [
        'store' => '',
        'run_now' => '',
        'files' => '',
        'download' => '',
        'container_env' => '',
    ];
@endphp
<div class="w-full space-y-6">

    <div class="rounded-xl border border-sky-500/25 bg-sky-500/5 px-4 py-3 text-sm text-sky-100/90">
        <p class="font-medium text-sky-100">Scheduled backups run from your StackPilot server</p>
        <p class="mt-1 text-[13px] text-sky-200/80 leading-relaxed">
            They are <strong>not</strong> cron jobs on the app VPS alone. On the machine hosting StackPilot (control plane), add a system cron entry that runs every minute:
            <code class="mx-1 rounded bg-slate-950/60 px-1.5 py-0.5 text-[12px] font-mono text-sky-100">* * * * * cd {{ base_path() }} && php artisan schedule:run >> /dev/null 2>&1</code>
            Each backup must be <strong>enabled</strong>, have a valid schedule (e.g. daily at 2am), and the target server needs <code class="font-mono text-[12px]">mysqldump</code> or <code class="font-mono text-[12px]">pg_dump</code> installed. Dockerized databases are supported through <code class="font-mono text-[12px]">docker exec</code> / <code class="font-mono text-[12px]">docker compose exec</code>. Test with “Run now”, then check <code class="font-mono text-[12px]">last run</code> below.
        </p>
    </div>

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Database Backups</h1>
            <p class="mt-1 text-sm text-slate-400">
                @if (($scope ?? 'project') === 'server')
                    Protect databases on this VPS before you import or deploy the app in sshship. Dumps run over SSH and stay on the server unless you choose S3.
                @else
                    Scheduled SSH database dumps — MySQL, PostgreSQL, or SQLite. Stored on the server or uploaded to S3.
                @endif
            </p>
            <p class="mt-1 text-xs text-slate-500">You can create multiple backup configurations on the same server, for example one per app, database, or container.</p>
        </div>
        <button onclick="document.getElementById('new-backup-form').classList.toggle('hidden')"
                class="btn-primary">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
            Add backup
        </button>
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            <svg class="h-4 w-4 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300 whitespace-pre-wrap break-words">
            {{ session('error') }}
        </div>
    @endif

    {{-- New backup form --}}
    <div id="new-backup-form" class="hidden rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
        <h2 class="text-sm font-semibold text-slate-200">New backup configuration</h2>
        <form method="POST" action="{{ $backupRoutes['store'] }}" class="space-y-4">
            @csrf
            @if ($inspectAppUrl)
                <div class="rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-3">
                    <div>
                        <p class="text-xs font-semibold text-slate-300">Detect from app folder</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">Read a local <code class="text-slate-400">.env</code> in the project root and prefill database settings. If the app uses Docker Compose, the backup form will also suggest the compose service and compose path.</p>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <input id="detect-app-path" type="text" placeholder="/var/www/myapp"
                               class="flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
                        <button type="button" onclick="detectBackupDb()"
                                class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                            Detect database
                        </button>
                    </div>
                    <p id="detect-app-status" class="hidden text-xs"></p>
                </div>
            @endif
            @if ($detectContainersUrl)
                <div class="rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-3">
                    <div>
                        <p class="text-xs font-semibold text-slate-300">Load Docker containers</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">Query Docker on this server and pick a container for the backup instead of typing its name manually.</p>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <button type="button" onclick="loadBackupContainers()"
                                class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                            Load containers
                        </button>
                        <select id="backup-container-picker"
                                class="hidden flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                            <option value="">— pick a container —</option>
                        </select>
                    </div>
                    <p id="backup-container-status" class="hidden text-xs"></p>
                </div>
            @endif
            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Name</label>
                    <input name="name" type="text" required placeholder="Daily production backup"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Database type</label>
                    <select name="db_type" id="db-type"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="mysql">MySQL / MariaDB</option>
                        <option value="postgres">PostgreSQL</option>
                        <option value="sqlite">SQLite</option>
                    </select>
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Execution mode</label>
                    <select name="execution_mode" id="backup-execution-mode"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="direct">Direct TCP connection</option>
                        <option value="docker_container">Docker container</option>
                        <option value="docker_compose">Docker Compose service</option>
                    </select>
                </div>
                <div class="space-y-1.5 db-host-port-field">
                    <label class="text-xs font-medium text-slate-300">Host</label>
                    <input name="db_host" type="text" value="127.0.0.1"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                </div>
                <div class="space-y-1.5 db-host-port-field">
                    <label class="text-xs font-medium text-slate-300">Port</label>
                    <input name="db_port" type="text" value="3306" id="db-port"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                </div>
                <div id="docker-container-fields" class="hidden space-y-1.5 md:col-span-2">
                    <label class="text-xs font-medium text-slate-300">Docker container name</label>
                    <input name="docker_container" type="text" placeholder="stackpilot-postgres"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
                    <p class="text-[11px] text-slate-500">StackPilot will run the dump with <code class="text-slate-400">docker exec &lt;container&gt;</code> on the target server.</p>
                </div>
                <div id="docker-project-path-field" class="hidden space-y-1.5 md:col-span-2">
                    <label class="text-xs font-medium text-slate-300">Project path on server (for .env)</label>
                    <input name="docker_compose_path" type="text" placeholder="/var/www/myapp"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
                    <p class="text-[11px] text-slate-500">Folder that contains your app <code class="text-slate-400">.env</code>, or the full path to the compose YAML file. Used when reading DB credentials from .env.</p>
                </div>
                <div id="docker-compose-fields" class="hidden md:col-span-2 grid md:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <label class="text-xs font-medium text-slate-300">Compose service name</label>
                        <input name="docker_compose_service" type="text" placeholder="postgres"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
                    </div>
                    <div class="space-y-1.5 md:col-span-2 hidden">
                        <label class="text-xs font-medium text-slate-300">Compose path or file</label>
                        <input type="text" disabled tabindex="-1" aria-hidden="true"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 opacity-50">
                    </div>
                    <p class="md:col-span-2 text-[11px] text-slate-500">For Docker Compose mode, also set the project path above.</p>
                </div>
                <div id="docker-env-keys-fields" class="hidden md:col-span-2 rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold text-slate-300">Container credentials</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Pick a container above, then load its environment and map user, password, and database.</p>
                        </div>
                        <button type="button" onclick="loadContainerEnv()"
                                class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                            Load container environment
                        </button>
                    </div>
                    <input type="hidden" name="docker_env_mode" id="docker-env-mode" value="auto">
                    <p id="docker-env-status" class="hidden text-xs"></p>
                    <p id="docker-env-filled-summary" class="hidden text-xs text-emerald-400/90"></p>
                    <div id="docker-env-pickers" class="hidden grid md:grid-cols-3 gap-3">
                        <div class="space-y-1.5">
                            <label class="text-xs font-medium text-slate-300">Which env var is the username?</label>
                            <select name="docker_env_user_key" id="docker-env-user-pick"
                                    onchange="applyContainerEnvMapping()"
                                    class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                                <option value="">— pick env var —</option>
                            </select>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-medium text-slate-300">Which env var is the password?</label>
                            <select name="docker_env_password_key" id="docker-env-pass-pick"
                                    onchange="applyContainerEnvMapping()"
                                    class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                                <option value="">— pick env var —</option>
                            </select>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-medium text-slate-300">Which env var is the database name?</label>
                            <select name="docker_env_db_key" id="docker-env-db-pick"
                                    onchange="applyContainerEnvMapping()"
                                    class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                                <option value="">— pick env var —</option>
                            </select>
                        </div>
                    </div>
                    <details id="docker-env-list-wrap" class="hidden rounded-lg border border-slate-800 bg-slate-950/60">
                        <summary class="cursor-pointer select-none px-3 py-2 text-xs text-slate-400 hover:text-slate-300">All environment variables</summary>
                        <ul id="docker-env-list" class="max-h-48 overflow-y-auto divide-y divide-slate-800 text-xs font-mono"></ul>
                    </details>
                    <p class="text-[11px] text-slate-500">These dropdowns pick which container env vars to use. The actual values are copied into Username, Password, and Database name below.</p>
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300" id="db-name-label">Database name</label>
                    <input name="db_name" type="text" required placeholder="my_database"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
                </div>
                <div class="space-y-1.5 db-connection-field">
                    <label class="text-xs font-medium text-slate-300">Username</label>
                    <input name="db_user" type="text" placeholder="root"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
                </div>
                <div class="space-y-1.5 db-connection-field">
                    <label class="text-xs font-medium text-slate-300">Password</label>
                    <input name="db_password" type="password"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 transition">
                </div>
                <div id="backup-connection-hint" class="hidden md:col-span-2 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2 text-[11px] text-slate-500">
                    Pick the database container, then use <strong class="text-slate-400">Load container environment</strong> to map credentials automatically. You can still edit username, password, and database below before saving.
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Schedule</label>
                    <select name="schedule"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="0 2 * * *">Daily at 2am</option>
                        <option value="0 0 * * *">Daily at midnight</option>
                        <option value="0 */6 * * *">Every 6 hours</option>
                        <option value="0 * * * *">Every hour</option>
                        <option value="0 0 * * 0">Weekly (Sunday)</option>
                        <option value="0 0 1 * *">Monthly (1st)</option>
                    </select>
                </div>
            </div>

            {{-- Storage --}}
            <div class="border-t border-slate-800 pt-4 space-y-3">
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Storage</p>
                <div class="flex flex-wrap gap-4">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="storage_type" value="server" checked
                               onchange="onStorageTypeChange('server')"
                               class="text-emerald-500">
                        <span class="text-sm text-slate-300">Save on server</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="storage_type" value="s3"
                               onchange="onStorageTypeChange('s3')"
                               class="text-emerald-500">
                        <span class="text-sm text-slate-300">Upload to S3</span>
                    </label>
                    @if (isset($storageServices) && $storageServices->isNotEmpty())
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="storage_type" value="storage_service"
                               onchange="onStorageTypeChange('storage_service')"
                               class="text-emerald-500">
                        <span class="text-sm text-slate-300">StackPilot Storage</span>
                        <span class="rounded-full bg-emerald-500/10 border border-emerald-500/30 px-1.5 py-0.5 text-[10px] text-emerald-400 font-medium">New</span>
                    </label>
                    @endif
                </div>
                <div class="grid md:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <label class="text-xs font-medium text-slate-300">Backup directory on server</label>
                        <input name="storage_path" type="text" value="/var/backups/stackpilot"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-xs font-medium text-slate-300">Keep last N backups</label>
                        <input name="keep_count" type="number" min="0" max="100" value="5"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 transition">
                        <p class="text-[11px] text-slate-500">After each successful backup, older dumps for this database are removed. Use 0 to keep forever.</p>
                    </div>
                </div>
                {{-- External S3 fields --}}
                <div id="s3-fields" class="hidden grid md:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <label class="text-xs font-medium text-slate-300">S3 Bucket</label>
                        <input name="s3_bucket" type="text" placeholder="my-backups-bucket"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-xs font-medium text-slate-300">Region</label>
                        <input name="s3_region" type="text" value="us-east-1"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-xs font-medium text-slate-300">Access Key</label>
                        <input name="s3_key" type="text"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-xs font-medium text-slate-300">Secret Key</label>
                        <input name="s3_secret" type="password"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 transition">
                    </div>
                </div>

                {{-- StackPilot Storage Service fields --}}
                @if (isset($storageServices) && $storageServices->isNotEmpty())
                <div id="storage-service-fields" class="hidden space-y-3">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-medium text-slate-300">Storage service</label>
                            <select name="storage_service_id" id="storage-service-select"
                                    onchange="onStorageServiceSelect(this.value)"
                                    class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                                <option value="">— pick a service —</option>
                                @foreach ($storageServices as $svc)
                                    <option value="{{ $svc->id }}"
                                            data-buckets="{{ $svc->buckets->pluck('name')->implode(',') }}">
                                        {{ $svc->name }} ({{ $svc->endpoint_url }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-medium text-slate-300">Bucket</label>
                            <select name="s3_bucket" id="storage-service-bucket"
                                    class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                                <option value="">— pick a service first —</option>
                            </select>
                        </div>
                    </div>
                    <p class="text-xs text-slate-500">Credentials are pulled automatically from the storage service.</p>
                </div>
                @endif
            </div>

            <div class="border-t border-slate-800 pt-4 space-y-3">
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Email notifications</p>
                <div class="flex flex-wrap gap-4">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="notify_on_success" value="1" checked class="text-emerald-500">
                        <span class="text-sm text-slate-300">Email when backup succeeds</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="notify_on_failure" value="1" checked class="text-emerald-500">
                        <span class="text-sm text-slate-300">Email when backup fails</span>
                    </label>
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Notification email</label>
                    <input name="notify_email" type="email" placeholder="Optional — defaults to your account email"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
                </div>
            </div>

            <div class="flex gap-3 pt-1">
                <button type="submit" class="btn-primary">Save backup</button>
                <button type="button" onclick="document.getElementById('new-backup-form').classList.add('hidden')"
                        class="text-sm text-slate-400 hover:text-slate-200">Cancel</button>
            </div>
        </form>
    </div>

    {{-- Backups list --}}
    @if ($backups->isEmpty())
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 py-16 text-center">
            <svg class="mx-auto h-10 w-10 text-slate-700 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 2.625c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125m16.5 2.625c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125"/>
            </svg>
            <p class="text-sm text-slate-400">No backups configured.</p>
            <p class="text-xs text-slate-600 mt-1">Add a backup to start scheduling automatic database dumps.</p>
        </div>
    @else
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-800 bg-slate-800/50">
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">Name</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider hidden md:table-cell">Database</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider hidden lg:table-cell">Schedule</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider hidden lg:table-cell">Last run</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">Status</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-slate-400 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                    @foreach ($backups as $backup)
                    <tr class="hover:bg-slate-800/30 transition-colors">
                        <td class="px-4 py-3.5">
                            <div class="flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full {{ $backup->enabled ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                                <div>
                                    <p class="font-medium text-slate-200">{{ $backup->name }}</p>
                                    <p class="text-[10px] text-slate-500">
                                        {{ strtoupper((string) ($backup->execution_mode ?? 'direct')) }}
                                        · {{ strtoupper($backup->storage_type) }}
                                        · keep {{ (int) ($backup->keep_count ?? 5) ?: 'all' }}
                                        · {{ $backup->lastSizeHuman() }}
                                    </p>
                                    @if ($backup->storage_type === 'server' && $backup->last_status === 'success' && $backup->last_file)
                                        <a href="{{ str_replace('__ID__', (string) $backup->id, $backupRoutes['download']) }}?path={{ urlencode((string) $backup->last_file) }}"
                                           class="mt-1 inline-flex items-center gap-1 text-[11px] text-emerald-400 hover:text-emerald-300 transition-colors">
                                            Download latest
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3.5 hidden md:table-cell">
                            <span class="rounded bg-slate-800 px-1.5 py-0.5 text-xs font-mono text-slate-300">{{ $backup->db_type }}</span>
                            <code class="ml-1 text-xs text-slate-400">{{ $backup->db_name }}</code>
                        </td>
                        <td class="px-4 py-3.5 hidden lg:table-cell text-xs">
                            <code class="text-slate-400">{{ $backup->schedule }}</code>
                            @if ($next = $backup->nextRunAt())
                                <p class="text-[10px] text-slate-500 mt-0.5">Next: {{ $next->timezone(config('app.timezone', 'UTC'))->format('M j, H:i T') }} ({{ $next->diffForHumans() }})</p>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 hidden lg:table-cell text-xs text-slate-500">
                            {{ $backup->last_run_at ? $backup->last_run_at->diffForHumans() : '—' }}
                        </td>
                        <td class="px-4 py-3.5">
                            @if ($backup->last_status === 'success')
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/30 px-2 py-0.5 text-xs text-emerald-400">
                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400" aria-hidden="true"></span>
                                    Success
                                </span>
                            @elseif ($backup->last_status === 'failed')
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-red-500/10 border border-red-500/30 px-2 py-0.5 text-xs text-red-400">
                                    <span class="h-1.5 w-1.5 rounded-full bg-red-400" aria-hidden="true"></span>
                                    Failed
                                </span>
                            @else
                                <span class="text-xs text-slate-600">Never run</span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <button type="button"
                                        onclick="toggleFiles({{ $backup->id }})"
                                        class="inline-flex items-center gap-1.5 rounded border border-slate-700 bg-slate-800 px-2.5 py-1 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-3.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 9v.75m18 3v.75a2.25 2.25 0 0 1-2.25 2.25h-5.379a1.5 1.5 0 0 1-1.06-.44l-2.122-2.12m0 0-1.94 1.939a1.5 1.5 0 0 0 0 2.122l1.939 1.94"/></svg>
                                    Files
                                </button>
                                @if($server)
                                    <a href="{{ route('servers.files', ['server' => $server, 'path' => $backup->storage_path]) }}"
                                       class="inline-flex items-center gap-1.5 rounded border border-slate-700 bg-slate-800 px-2.5 py-1 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                                        Open folder
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                                    </a>
                                @endif
                                <button type="button" onclick="runBackup({{ $backup->id }}, this)"
                                        class="inline-flex items-center gap-1.5 rounded border border-slate-700 bg-slate-800 px-2.5 py-1 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653v12.694c0 .54.59.87 1.06.607l10.11-5.673a.75.75 0 0 0 0-1.32L6.31 5.045a.75.75 0 0 0-1.06.608Z"/></svg>
                                    Run now
                                </button>
                                <form method="POST" action="{{ str_replace('__ID__', (string) $backup->id, $backupRoutes['destroy']) }}"
                                      onsubmit="return confirm('Delete this backup config?')" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="rounded border border-slate-700 bg-slate-800 p-1.5 text-slate-400 hover:text-red-400 hover:border-red-500/40 transition-colors">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <tr id="files-row-{{ $backup->id }}" class="hidden bg-slate-950/20">
                        <td colspan="6" class="px-4 py-4">
                            <div class="rounded-lg border border-slate-800 bg-slate-950/40 p-4">
                                <div class="flex items-start justify-between gap-4">
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold text-slate-300">Backup files</p>
                                        <p class="text-[11px] text-slate-500 mt-0.5 font-mono break-all">{{ $backup->storage_path }}</p>
                                    </div>
                                    <button type="button" onclick="toggleFiles({{ $backup->id }})"
                                            class="text-xs text-slate-500 hover:text-slate-300 transition-colors">
                                        Close
                                    </button>
                                </div>

                                <div class="mt-3">
                                    @if($backup->storage_type === 's3')
                                        <p class="text-xs text-slate-400">S3 listing is not enabled yet on this instance.</p>
                                    @elseif(! $server)
                                        <p class="text-xs text-slate-400">No server is attached to this project.</p>
                                    @else
                                        <div id="files-loading-{{ $backup->id }}" class="text-xs text-slate-500">Loading…</div>
                                        <div id="files-error-{{ $backup->id }}" class="hidden text-xs text-red-400"></div>
                                        <table id="files-table-{{ $backup->id }}" class="hidden w-full text-xs mt-2">
                                            <thead>
                                                <tr class="text-slate-500 border-b border-slate-800">
                                                    <th class="py-2 text-left font-medium">File</th>
                                                    <th class="py-2 text-left font-medium">Size</th>
                                                    <th class="py-2 text-left font-medium">Modified</th>
                                                    <th class="py-2 text-right font-medium">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody id="files-body-{{ $backup->id }}" class="divide-y divide-slate-800/60"></tbody>
                                        </table>
                                    @endif
                                </div>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Run now toast --}}
    <div id="backup-toast" class="hidden fixed bottom-6 right-6 z-50 w-96 rounded-xl border border-slate-700 bg-slate-900 shadow-2xl p-4 space-y-2">
        <div class="flex items-center justify-between">
            <p id="backup-toast-title" class="text-sm font-semibold text-slate-200">Running…</p>
            <button type="button" onclick="document.getElementById('backup-toast').classList.add('hidden')" class="text-slate-500 hover:text-slate-300" aria-label="Close">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <pre id="backup-toast-output" class="text-xs font-mono text-slate-400 bg-slate-950 rounded p-2 max-h-40 overflow-y-auto whitespace-pre-wrap"></pre>
    </div>

</div>

<script>
const CSRF = document.querySelector('meta[name=csrf-token]')?.content ?? '{{ csrf_token() }}';

function onStorageTypeChange(type) {
    document.getElementById('s3-fields')?.classList.add('hidden');
    document.getElementById('storage-service-fields')?.classList.add('hidden');
    if (type === 's3') document.getElementById('s3-fields')?.classList.remove('hidden');
    if (type === 'storage_service') document.getElementById('storage-service-fields')?.classList.remove('hidden');
}

function onStorageServiceSelect(svcId) {
    const sel = document.getElementById('storage-service-select');
    const opt = sel?.querySelector(`option[value="${svcId}"]`);
    const bucketSel = document.getElementById('storage-service-bucket');
    if (!bucketSel) return;
    bucketSel.innerHTML = '<option value="">— pick a bucket —</option>';
    const buckets = (opt?.dataset.buckets ?? '').split(',').filter(Boolean);
    for (const b of buckets) {
        const o = document.createElement('option');
        o.value = o.textContent = b;
        bucketSel.appendChild(o);
    }
}

function syncBackupExecutionMode() {
    const executionMode = document.getElementById('backup-execution-mode')?.value || 'direct';
    const isDocker = executionMode === 'docker_container' || executionMode === 'docker_compose';
    document.getElementById('docker-container-fields')?.classList.toggle('hidden', executionMode !== 'docker_container');
    document.getElementById('docker-compose-fields')?.classList.toggle('hidden', executionMode !== 'docker_compose');
    document.getElementById('docker-project-path-field')?.classList.toggle('hidden', !isDocker);
    document.getElementById('backup-connection-hint')?.classList.toggle('hidden', executionMode === 'direct');
    document.getElementById('docker-env-keys-fields')?.classList.toggle('hidden', !isDocker);

    const hostInput = document.querySelector('input[name="db_host"]');
    const portInput = document.getElementById('db-port');
    document.querySelectorAll('.db-host-port-field').forEach((el) => {
        el.style.display = executionMode === 'direct' ? '' : 'none';
    });
    if (executionMode !== 'direct' && hostInput) {
        hostInput.value = '';
    }
    if (executionMode !== 'direct' && portInput) {
        portInput.value = '';
    }
}

function syncDockerEnvKeysMode() {
    // Pickers are shown after loadContainerEnv().
}

function populateEnvPickers(items, suggested = {}) {
    const userPick = document.getElementById('docker-env-user-pick');
    const passPick = document.getElementById('docker-env-pass-pick');
    const dbPick = document.getElementById('docker-env-db-pick');
    const pickers = document.getElementById('docker-env-pickers');
    const listWrap = document.getElementById('docker-env-list-wrap');
    const listEl = document.getElementById('docker-env-list');
    if (!userPick || !passPick || !dbPick || !pickers) return;

    BACKUP_CONTAINER_ENV = {};
    for (const item of Array.isArray(items) ? items : []) {
        if (item?.key) BACKUP_CONTAINER_ENV[item.key] = item.value ?? '';
    }

    for (const select of [userPick, passPick, dbPick]) {
        const current = select.value;
        select.innerHTML = '<option value="">— pick env var —</option>';
        for (const item of Array.isArray(items) ? items : []) {
            const option = document.createElement('option');
            option.value = item.key;
            option.textContent = item.key + ' = ' + (item.masked ?? item.value ?? '');
            select.appendChild(option);
        }
        if (current && BACKUP_CONTAINER_ENV[current] !== undefined) {
            select.value = current;
        }
    }

    if (suggested.user) userPick.value = suggested.user;
    if (suggested.password) passPick.value = suggested.password;
    if (suggested.database) dbPick.value = suggested.database;

    pickers.classList.remove('hidden');

    if (listEl && listWrap) {
        listEl.innerHTML = '';
        for (const item of Array.isArray(items) ? items : []) {
            const li = document.createElement('li');
            li.className = 'px-3 py-1.5 flex justify-between gap-3 text-slate-400';
            li.innerHTML = `<span class="text-slate-300">${item.key}</span><span class="truncate">${item.masked ?? item.value ?? ''}</span>`;
            listEl.appendChild(li);
        }
        listWrap.classList.toggle('hidden', !items.length);
    }

    applyContainerEnvMapping();
}

function applyContainerEnvMapping() {
    const userPick = document.getElementById('docker-env-user-pick');
    const passPick = document.getElementById('docker-env-pass-pick');
    const dbPick = document.getElementById('docker-env-db-pick');
    const modeEl = document.getElementById('docker-env-mode');
    const userInput = document.querySelector('input[name="db_user"]');
    const passInput = document.querySelector('input[name="db_password"]');
    const nameInput = document.querySelector('input[name="db_name"]');

    const userKey = userPick?.value || '';
    const passKey = passPick?.value || '';
    const dbKey = dbPick?.value || '';

    if (modeEl) {
        modeEl.value = (userKey || passKey || dbKey) ? 'env_keys' : 'auto';
    }

    if (userInput && userKey && BACKUP_CONTAINER_ENV[userKey] !== undefined) {
        userInput.value = BACKUP_CONTAINER_ENV[userKey];
    }
    if (passInput && passKey && BACKUP_CONTAINER_ENV[passKey] !== undefined) {
        passInput.value = BACKUP_CONTAINER_ENV[passKey];
    }
    if (nameInput && dbKey && BACKUP_CONTAINER_ENV[dbKey] !== undefined) {
        nameInput.value = BACKUP_CONTAINER_ENV[dbKey];
    }

    const summaryEl = document.getElementById('docker-env-filled-summary');
    if (summaryEl) {
        const bits = [];
        if (userInput?.value) bits.push('user: ' + userInput.value);
        if (nameInput?.value) bits.push('database: ' + nameInput.value);
        if (passInput?.value) bits.push('password: set');
        if (bits.length) {
            summaryEl.textContent = 'Filled credentials from container env — ' + bits.join(', ');
            summaryEl.classList.remove('hidden');
        } else {
            summaryEl.textContent = '';
            summaryEl.classList.add('hidden');
        }
    }
}

async function loadContainerEnv(options = {}) {
    const statusEl = document.getElementById('docker-env-status');
    const executionMode = document.getElementById('backup-execution-mode')?.value || 'direct';
    const container = document.querySelector('input[name="docker_container"]')?.value?.trim() || '';
    const composeService = document.querySelector('input[name="docker_compose_service"]')?.value?.trim() || '';
    const composePath = document.querySelector('input[name="docker_compose_path"]')?.value?.trim() || '';

    if (!CONTAINER_ENV_URL) return;
    if (executionMode === 'docker_container' && !container) {
        if (!options.quiet && statusEl) {
            statusEl.textContent = 'Pick a Docker container first.';
            statusEl.className = 'text-xs text-amber-300';
            statusEl.classList.remove('hidden');
        }
        return;
    }
    if (executionMode === 'docker_compose' && !composeService) {
        if (!options.quiet && statusEl) {
            statusEl.textContent = 'Enter the compose service name first.';
            statusEl.className = 'text-xs text-amber-300';
            statusEl.classList.remove('hidden');
        }
        return;
    }

    if (statusEl) {
        statusEl.textContent = 'Reading container environment from the server…';
        statusEl.className = 'text-xs text-slate-400';
        statusEl.classList.remove('hidden');
    }

    try {
        const url = new URL(CONTAINER_ENV_URL, window.location.origin);
        if (executionMode === 'docker_compose') {
            url.searchParams.set('compose_service', composeService);
            if (composePath) url.searchParams.set('compose_path', composePath);
        } else {
            url.searchParams.set('container', container);
        }

        const res = await fetch(url.toString(), { headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            throw new Error(data.message || 'Could not load container environment.');
        }

        populateEnvPickers(data.items || [], data.suggested || {});

        if (statusEl) {
            const count = (data.items || []).length;
            statusEl.textContent = count
                ? `Loaded ${count} environment variable${count === 1 ? '' : 's'}. Pick user, password, and database below — credentials were filled automatically where possible.`
                : 'No environment variables were found in that container.';
            statusEl.className = 'text-xs text-emerald-400';
        }
    } catch (e) {
        if (statusEl) {
            statusEl.textContent = e.message || 'Failed to load container environment.';
            statusEl.className = 'text-xs text-red-400';
        }
    }
}

function syncBackupDbType() {
    const typeEl = document.getElementById('db-type');
    if (!typeEl) return;

    const ports = { mysql: '3306', mariadb: '3306', postgres: '5432', sqlite: '' };
    const portEl = document.getElementById('db-port');
    const nameLabel = document.getElementById('db-name-label');
    if (portEl && !portEl.value) portEl.value = ports[typeEl.value] ?? '';
    if (nameLabel) nameLabel.textContent = typeEl.value === 'sqlite' ? 'SQLite file path on server' : 'Database name';
    document.querySelectorAll('.db-connection-field').forEach(el => {
        el.style.display = typeEl.value === 'sqlite' ? 'none' : '';
    });
    if (typeEl.value === 'sqlite') {
        document.querySelectorAll('.db-host-port-field').forEach((el) => {
            el.style.display = 'none';
        });
        document.getElementById('backup-connection-hint')?.classList.add('hidden');
    } else {
        syncBackupExecutionMode();
    }
}

document.getElementById('backup-execution-mode')?.addEventListener('change', syncBackupExecutionMode);
document.getElementById('db-type')?.addEventListener('change', function() {
    const portEl = document.getElementById('db-port');
    const ports = { mysql: '3306', mariadb: '3306', postgres: '5432', sqlite: '' };
    if (portEl) portEl.value = ports[this.value] ?? '';
    syncBackupDbType();
});
syncBackupExecutionMode();
syncBackupDbType();

async function runBackup(id, btn) {
    const toast  = document.getElementById('backup-toast');
    const title  = document.getElementById('backup-toast-title');
    const output = document.getElementById('backup-toast-output');
    const orig   = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Running…';
    title.textContent = 'Running backup…';
    title.className = 'text-sm font-semibold text-slate-200';
    output.textContent = '';
    toast.classList.remove('hidden');

    try {
        const url = @json($backupRoutes['run_now']).replace('__ID__', id);
        const res = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' } });
        const data = await res.json();
        title.textContent = data.ok ? `Backup complete${data.size ? ' · ' + data.size : ''}` : 'Backup failed';
        title.className = 'text-sm font-semibold ' + (data.ok ? 'text-emerald-400' : 'text-red-400');
        output.textContent = data.output || data.error || '(no output)';
        if (data.ok) setTimeout(() => location.reload(), 3000);
    } catch (e) {
        title.textContent = 'Error';
        output.textContent = e.message;
    }
    btn.disabled = false;
    btn.textContent = orig;
}

const BACKUP_FILES_URL = @json($backups->mapWithKeys(fn ($backup) => [$backup->id => str_replace('__ID__', (string) $backup->id, $backupRoutes['files'])]));
const BACKUP_DOWNLOAD_URL = @json($backups->mapWithKeys(fn ($backup) => [$backup->id => str_replace('__ID__', (string) $backup->id, $backupRoutes['download'])]));
const BACKUP_DELETE_FILE_URL = @json($backups->mapWithKeys(fn ($backup) => [$backup->id => str_replace('__ID__', (string) $backup->id, $backupRoutes['delete_file'] ?? '')]));
const INSPECT_APP_URL = @json($inspectAppUrl);
const DETECT_CONTAINERS_URL = @json($detectContainersUrl);
const CONTAINER_ENV_URL = @json($backupRoutes['container_env'] ?? null);
let BACKUP_CONTAINER_ITEMS = [];
let BACKUP_CONTAINER_ENV = {};

function humanBytes(bytes) {
    const b = Number(bytes || 0);
    if (!b) return '—';
    const u = ['B','KB','MB','GB','TB'];
    let v = b, i = 0;
    while (v >= 1024 && i < u.length - 1) { v /= 1024; i++; }
    return (Math.round(v * 10) / 10) + ' ' + u[i];
}

function applyBackupContainer(item, options = {}) {
    if (!item) return;

    const executionMode = document.getElementById('backup-execution-mode');
    const containerInput = document.querySelector('input[name="docker_container"]');
    const composeServiceInput = document.querySelector('input[name="docker_compose_service"]');
    const composePathInput = document.querySelector('input[name="docker_compose_path"]');
    const statusEl = document.getElementById('backup-container-status');
    const mode = options.executionMode || 'docker_container';
    const announce = options.announce !== false;

    if (executionMode) {
        executionMode.value = mode;
        syncBackupExecutionMode();
    }

    if (containerInput) {
        containerInput.value = item.name || '';
    }

    if (composeServiceInput) {
        composeServiceInput.value = options.composeService || item.compose_service || composeServiceInput.value || '';
    }

    if (composePathInput && options.composePath) {
        composePathInput.value = options.composePath;
    }

    if (statusEl && announce) {
        const extra = (options.composeService || item.compose_service) ? ` (compose service: ${options.composeService || item.compose_service})` : '';
        const modeLabel = mode === 'docker_compose' ? ' for Docker Compose backup' : ' for Docker container backup';
        statusEl.textContent = `Selected container ${item.name}${extra}${modeLabel}. Loading environment…`;
        statusEl.className = 'text-xs text-emerald-400';
        statusEl.classList.remove('hidden');
    }

    if (options.loadEnv !== false) {
        loadContainerEnv({ quiet: true });
    }
}

function scoreBackupContainerMatch(item, context = {}) {
    if (!item) return -1;

    const tokens = [
        item.name || '',
        item.image || '',
        item.compose_service || '',
        item.compose_project || '',
    ].map((v) => String(v).toLowerCase());

    let score = 0;
    const composeService = String(context.composeService || '').toLowerCase();
    const host = String(context.host || '').toLowerCase();
    const engine = String(context.engine || '').toLowerCase();

    if (composeService) {
        if (String(item.compose_service || '').toLowerCase() === composeService) score += 100;
        if (String(item.name || '').toLowerCase() === composeService) score += 70;
        if (tokens.some((token) => token.includes(composeService))) score += 35;
    }

    if (host && host !== '127.0.0.1' && host !== 'localhost') {
        if (String(item.name || '').toLowerCase() === host) score += 60;
        if (String(item.compose_service || '').toLowerCase() === host) score += 80;
        if (tokens.some((token) => token.includes(host))) score += 25;
    }

    if (engine) {
        const engineAliases = {
            mysql: ['mysql', 'mariadb'],
            postgres: ['postgres', 'postgresql', 'pg'],
        };
        const aliases = engineAliases[engine] || [engine];
        if (aliases.some((alias) => tokens.some((token) => token.includes(alias)))) {
            score += 20;
        }
    }

    if (item.running) score += 5;

    return score;
}

function findBestBackupContainer(items, context = {}) {
    const ranked = (Array.isArray(items) ? items : [])
        .map((item) => ({ item, score: scoreBackupContainerMatch(item, context) }))
        .filter((entry) => entry.score > 0)
        .sort((a, b) => b.score - a.score);

    return ranked[0]?.item || null;
}

async function loadBackupContainers(options = {}) {
    const picker = document.getElementById('backup-container-picker');
    const statusEl = document.getElementById('backup-container-status');
    if (!picker || !statusEl || !DETECT_CONTAINERS_URL) return;

    statusEl.textContent = 'Loading Docker containers from the server...';
    statusEl.className = 'text-xs text-slate-400';
    statusEl.classList.remove('hidden');
    picker.classList.add('hidden');
    picker.innerHTML = '<option value="">— pick a container —</option>';

    try {
        const res = await fetch(DETECT_CONTAINERS_URL, { headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            throw new Error(data.message || 'Could not load Docker containers.');
        }

        if (!data.docker) {
            statusEl.textContent = 'Docker is not installed on this server.';
            statusEl.className = 'text-xs text-amber-300';
            return;
        }

        const items = Array.isArray(data.items) ? data.items : [];
        BACKUP_CONTAINER_ITEMS = items;
        if (!items.length) {
            statusEl.textContent = 'No Docker containers were found on this server.';
            statusEl.className = 'text-xs text-amber-300';
            return;
        }

        for (const item of items) {
            const option = document.createElement('option');
            option.value = item.name || '';
            const bits = [item.name || 'container'];
            if (item.image) bits.push(item.image);
            if (item.status) bits.push(item.status);
            option.textContent = bits.join(' · ');
            picker.appendChild(option);
        }

        picker.onchange = () => {
            const item = BACKUP_CONTAINER_ITEMS.find((row) => row.name === picker.value);
            applyBackupContainer(item || null);
        };
        picker.classList.remove('hidden');

        const matched = findBestBackupContainer(items, options.match || {});
        if (matched) {
            picker.value = matched.name || '';
            applyBackupContainer(matched, {
                executionMode: options.executionMode || 'docker_container',
                composeService: options.composeService || '',
                composePath: options.composePath || '',
                announce: false,
            });

            const extra = matched.compose_service ? ` (compose service: ${matched.compose_service})` : '';
            statusEl.textContent = `Loaded ${items.length} container${items.length === 1 ? '' : 's'} and matched ${matched.name}${extra}.`;
        } else {
            statusEl.textContent = `Loaded ${items.length} container${items.length === 1 ? '' : 's'}. Pick one to fill the form.`;
        }
        statusEl.className = 'text-xs text-emerald-400';
    } catch (e) {
        statusEl.textContent = e.message || 'Failed to load containers.';
        statusEl.className = 'text-xs text-red-400';
    }
}

async function toggleFiles(id) {
    const row = document.getElementById('files-row-' + id);
    if (!row) return;
    const opening = row.classList.contains('hidden');
    row.classList.toggle('hidden');
    if (!opening) return;
    await loadFiles(id);
}

async function loadFiles(id) {
    const loading = document.getElementById('files-loading-' + id);
    const errEl = document.getElementById('files-error-' + id);
    const table = document.getElementById('files-table-' + id);
    const body = document.getElementById('files-body-' + id);
    if (!loading || !errEl || !table || !body) return;

    errEl.classList.add('hidden');
    table.classList.add('hidden');
    loading.classList.remove('hidden');
    body.innerHTML = '';

    const storagePath = document.querySelector('#files-row-' + id + ' .font-mono')?.textContent?.trim() || '';
    const listUrl = BACKUP_FILES_URL[id];
    if (!listUrl) {
        loading.textContent = 'File listing is not available.';
        return;
    }

    try {
        const r = await fetch(listUrl, { headers: { 'Accept': 'application/json' }});
        const j = await r.json();
        if (!r.ok || !j.ok) {
            throw new Error(j.message || 'Could not list directory.');
        }

        const items = Array.isArray(j.items) ? j.items : (Array.isArray(j.entries) ? j.entries : []);
        const files = items
            .filter(it => it && (it.type === 'file' || it.type === 'f') && typeof it.name === 'string' && it.name.endsWith('.gz'))
            .sort((a,b) => String(b.name || '').localeCompare(String(a.name || '')));

        if (!files.length) {
            loading.textContent = 'No backup files found in this folder yet. Run a backup first, then refresh this list.';
            return;
        }

        const downloadBase = BACKUP_DOWNLOAD_URL[id];
        const deleteBase = BACKUP_DELETE_FILE_URL[id] || '';
        for (const f of files) {
            const fullPath = storagePath.endsWith('/') ? (storagePath + f.name) : (storagePath + '/' + f.name);
            const dl = new URL(downloadBase, window.location.origin);
            dl.searchParams.set('path', fullPath);
            const tr = document.createElement('tr');
            const deleteBtn = deleteBase
                ? `<button type="button" class="ml-3 text-red-400 hover:text-red-300 transition-colors"
                           onclick="deleteBackupFile(${id}, ${JSON.stringify(fullPath)}, this)">Delete</button>`
                : '';
            tr.innerHTML = `
                <td class="py-2 pr-3 font-mono text-slate-200 break-all">${f.name}</td>
                <td class="py-2 pr-3 text-slate-400">${humanBytes(f.size)}</td>
                <td class="py-2 pr-3 text-slate-500">${f.mtime_human || ''}</td>
                <td class="py-2 text-right whitespace-nowrap">
                    <a class="text-emerald-400 hover:text-emerald-300 transition-colors"
                       href="${dl.toString()}"
                       download="${f.name}">
                        Download
                    </a>
                    ${deleteBtn}
                </td>
            `;
            body.appendChild(tr);
        }

        loading.classList.add('hidden');
        table.classList.remove('hidden');
    } catch (e) {
        loading.classList.add('hidden');
        errEl.textContent = e.message || 'Failed to list files.';
        errEl.classList.remove('hidden');
    }
}


async function deleteBackupFile(id, path, btn) {
    if (!confirm('Delete this backup file from the server?')) return;
    const url = BACKUP_DELETE_FILE_URL[id];
    if (!url) {
        alert('Delete is not available for this backup.');
        return;
    }
    const orig = btn?.textContent;
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Deleting…';
    }
    try {
        const res = await fetch(url, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': CSRF,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ path }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            throw new Error(data.message || data.error || 'Could not delete file.');
        }
        await loadFiles(id);
    } catch (e) {
        alert(e.message || 'Delete failed.');
        if (btn) {
            btn.disabled = false;
            btn.textContent = orig || 'Delete';
        }
    }
}


async function detectBackupDb() {
    const pathInput = document.getElementById('detect-app-path');
    const statusEl = document.getElementById('detect-app-status');
    if (!pathInput || !statusEl || !INSPECT_APP_URL) return;

    const path = pathInput.value.trim();
    if (!path) {
        statusEl.textContent = 'Enter the app folder path on this server.';
        statusEl.className = 'text-xs text-red-400';
        statusEl.classList.remove('hidden');
        return;
    }

    statusEl.textContent = 'Reading .env on the server…';
    statusEl.className = 'text-xs text-slate-400';
    statusEl.classList.remove('hidden');

    try {
        const url = new URL(INSPECT_APP_URL, window.location.origin);
        url.searchParams.set('path', path);
        const res = await fetch(url.toString(), { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            throw new Error(data.message || 'Could not inspect that folder.');
        }

        const db = data.backup_db || data.db || {};
        if (!db.engine || db.engine === 'mongo') {
            statusEl.textContent = 'No local MySQL or PostgreSQL database was found in .env for that folder.';
            statusEl.className = 'text-xs text-amber-300';
            return;
        }

        const typeEl = document.getElementById('db-type');
        const portEl = document.getElementById('db-port');
        const nameInput = document.querySelector('input[name="db_name"]');
        const hostInput = document.querySelector('input[name="db_host"]');
        const userInput = document.querySelector('input[name="db_user"]');
        const passInput = document.querySelector('input[name="db_password"]');
        const nameField = document.querySelector('input[name="name"]');
        const executionModeEl = document.getElementById('backup-execution-mode');
        const composeServiceInput = document.querySelector('input[name="docker_compose_service"]');
        const composePathInput = document.querySelector('input[name="docker_compose_path"]');
        const envModeEl = document.getElementById('docker-env-mode');
        const envUserKeyInput = document.getElementById('docker-env-user-pick');
        const envPassKeyInput = document.getElementById('docker-env-pass-pick');
        const envDbKeyInput = document.getElementById('docker-env-db-pick');

        if (typeEl) {
            typeEl.value = db.engine === 'postgres' ? 'postgres' : (db.engine === 'sqlite' ? 'sqlite' : 'mysql');
        }
        if (typeEl) typeEl.dispatchEvent(new Event('change'));
        if (executionModeEl && db.suggested_execution_mode) {
            executionModeEl.value = String(db.suggested_execution_mode);
            syncBackupExecutionMode();
        }
        if (portEl && db.port) portEl.value = String(db.port);
        if (hostInput) hostInput.value = db.suggested_execution_mode === 'direct' ? (db.host || '127.0.0.1') : '';
        if (nameInput && db.name) nameInput.value = db.name;
        if (userInput && db.user) userInput.value = db.user;
        if (passInput && db.password) passInput.value = db.password;
        if (composeServiceInput && db.docker_compose_service) composeServiceInput.value = db.docker_compose_service;
        if (composePathInput && db.docker_compose_path) composePathInput.value = db.docker_compose_path;
        if (composePathInput && !composePathInput.value && db.project_root) composePathInput.value = db.project_root;
        if (envModeEl && db.env_keys) {
            envModeEl.value = 'env_keys';
        }
        if (envUserKeyInput && db.env_keys?.user) envUserKeyInput.value = db.env_keys.user;
        if (envPassKeyInput && db.env_keys?.password) envPassKeyInput.value = db.env_keys.password;
        if (envDbKeyInput && db.env_keys?.database) envDbKeyInput.value = db.env_keys.database;
        applyContainerEnvMapping();
        if (nameField && !nameField.value && db.name) {
            nameField.value = `${db.name} backup`;
        }

        const hasDockerMarker = Array.isArray(data.markers) && data.markers.includes('docker');
        if (db.suggested_execution_mode === 'docker_compose' || hasDockerMarker) {
            await loadBackupContainers({
                executionMode: db.suggested_execution_mode === 'docker_compose' ? 'docker_compose' : 'docker_container',
                composeService: db.docker_compose_service || '',
                composePath: db.docker_compose_path || '',
                match: {
                    composeService: db.docker_compose_service || '',
                    host: db.host || '',
                    engine: db.engine || '',
                },
            });
        }

        const modeLabel = db.suggested_execution_mode === 'docker_compose'
            ? ' Suggested Docker Compose backup settings were filled too.'
            : '';
        statusEl.textContent = `Detected ${db.engine} database “${db.name || 'database'}” from .env.${modeLabel} Review the fields, then save.`;
        statusEl.className = 'text-xs text-emerald-400';
    } catch (e) {
        statusEl.textContent = e.message || 'Detection failed.';
        statusEl.className = 'text-xs text-red-400';
    }
}
</script>
@endsection

