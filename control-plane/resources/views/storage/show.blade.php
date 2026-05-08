@extends('layouts.app')
@section('title', $service->name . ' — Storage')

@section('breadcrumb')
    <a href="{{ route('storage.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Object Storage</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">{{ $service->name }}</span>
@endsection

@section('content')
<div class="w-full space-y-6">

    {{-- Header --}}
    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex items-center gap-3">
                <h1 class="text-xl font-semibold text-slate-50 truncate">{{ $service->name }}</h1>
                <span class="shrink-0 inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $service->statusBadgeClass() }}">
                    {{ $service->statusLabel() }}
                </span>
            </div>
            <p class="mt-1 text-sm text-slate-400">
                Server: <span class="text-slate-300">{{ $service->server?->name }}</span>
                &nbsp;·&nbsp; Port: <code class="text-slate-300">{{ $service->port }}</code>
                @if ($service->endpoint_url)
                    &nbsp;·&nbsp; <code class="text-slate-300">{{ $service->endpoint_url }}</code>
                @endif
            </p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            @if (in_array($service->status, ['pending', 'error']))
                <form method="POST" action="{{ route('storage.reprovision', $service) }}">
                    @csrf
                    <button type="submit"
                            class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                        ↻ Re-provision
                    </button>
                </form>
            @endif
            <form method="POST" action="{{ route('storage.destroy', $service) }}"
                  onsubmit="return confirm('Delete this storage service? MinIO will keep running on the server until you stop it manually.')">
                @csrf @method('DELETE')
                <button type="submit"
                        class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-red-400 hover:border-red-500/40 hover:bg-slate-700 transition-colors">
                    Delete
                </button>
            </form>
        </div>
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            <svg class="h-4 w-4 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
            {{ session('status') }}
        </div>
    @endif

    @if ($service->status === 'provisioning')
        <div class="flex items-center gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
            <svg class="h-4 w-4 shrink-0 animate-spin" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
            </svg>
            Provisioning in progress — MinIO is being installed on your server. Refresh in a moment.
        </div>
    @endif

    @if ($service->status === 'error' && $service->provision_output)
        <div class="rounded-xl border border-red-500/30 bg-red-500/5 p-4 space-y-2">
            <p class="text-sm font-semibold text-red-400">Provisioning failed</p>
            <pre class="text-xs font-mono text-red-300/70 bg-slate-950/60 rounded p-3 overflow-x-auto max-h-48 whitespace-pre-wrap">{{ $service->provision_output }}</pre>
            <p class="text-xs text-slate-400">Fix any issues above, then click <strong>Re-provision</strong>.</p>
        </div>
    @endif

    @if ($service->isActive())
    {{-- Credentials card --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-200">Connection credentials</h2>
            <span class="text-xs text-slate-500">Keep these safe — treat them like passwords.</span>
        </div>

        <div class="grid sm:grid-cols-2 gap-4 text-sm">
            <div class="space-y-1">
                <p class="text-xs font-medium text-slate-500 uppercase tracking-wider">Endpoint</p>
                <div class="flex items-center gap-2">
                    <code id="cred-endpoint" class="flex-1 font-mono text-slate-200 bg-slate-950 rounded px-3 py-2 text-xs">{{ $service->endpoint_url }}</code>
                    <button onclick="copyField('cred-endpoint')" class="text-slate-500 hover:text-emerald-400 transition-colors" title="Copy">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                    </button>
                </div>
            </div>
            <div class="space-y-1">
                <p class="text-xs font-medium text-slate-500 uppercase tracking-wider">Region</p>
                <code class="block font-mono text-slate-200 bg-slate-950 rounded px-3 py-2 text-xs">us-east-1</code>
            </div>
            <div class="space-y-1">
                <p class="text-xs font-medium text-slate-500 uppercase tracking-wider">Access Key</p>
                <div class="flex items-center gap-2">
                    <code id="cred-access" class="flex-1 font-mono text-slate-200 bg-slate-950 rounded px-3 py-2 text-xs">{{ $service->access_key }}</code>
                    <button onclick="copyField('cred-access')" class="text-slate-500 hover:text-emerald-400 transition-colors" title="Copy">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                    </button>
                </div>
            </div>
            <div class="space-y-1">
                <p class="text-xs font-medium text-slate-500 uppercase tracking-wider">Secret Key</p>
                <div class="flex items-center gap-2">
                    <code id="cred-secret" class="flex-1 font-mono text-slate-200 bg-slate-950 rounded px-3 py-2 text-xs blur-sm hover:blur-none transition-all cursor-pointer select-all" title="Click to reveal">{{ $service->secret_key }}</code>
                    <button onclick="copyField('cred-secret')" class="text-slate-500 hover:text-emerald-400 transition-colors" title="Copy">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Code snippets --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3 flex items-center gap-3">
            <h2 class="text-sm font-semibold text-slate-200">Quick-start snippets</h2>
            <div class="flex gap-1" id="snippet-tabs">
                @foreach (['aws-cli', 'python', 'laravel', 'nodejs'] as $tab)
                    <button onclick="switchTab('{{ $tab }}')"
                            id="tab-{{ $tab }}"
                            class="rounded px-2.5 py-1 text-xs font-medium transition-colors {{ $loop->first ? 'bg-slate-700 text-slate-100' : 'text-slate-400 hover:text-slate-200' }}">
                        {{ ['aws-cli' => 'AWS CLI', 'python' => 'Python', 'laravel' => 'Laravel', 'nodejs' => 'Node.js'][$tab] }}
                    </button>
                @endforeach
            </div>
        </div>

        @php
            $endpoint = $service->endpoint_url;
            $accessKey = $service->access_key;
            $firstBucket = $service->buckets->first()?->name ?? 'my-bucket';
        @endphp

        <div id="snippet-aws-cli" class="snippet-panel">
            <pre class="text-xs font-mono text-slate-300 bg-slate-950/60 p-5 overflow-x-auto"><code>aws configure set aws_access_key_id {{ $accessKey }}
aws configure set aws_secret_access_key &lt;your-secret-key&gt;

# List buckets
aws s3 ls --endpoint-url {{ $endpoint }}

# Upload a file
aws s3 cp myfile.tar.gz s3://{{ $firstBucket }}/ --endpoint-url {{ $endpoint }}

# Download a file
aws s3 cp s3://{{ $firstBucket }}/myfile.tar.gz ./ --endpoint-url {{ $endpoint }}</code></pre>
        </div>

        <div id="snippet-python" class="snippet-panel hidden">
            <pre class="text-xs font-mono text-slate-300 bg-slate-950/60 p-5 overflow-x-auto"><code>import boto3

s3 = boto3.client(
    "s3",
    endpoint_url="{{ $endpoint }}",
    aws_access_key_id="{{ $accessKey }}",
    aws_secret_access_key="&lt;your-secret-key&gt;",
    region_name="us-east-1",
)

# List buckets
print(s3.list_buckets())

# Upload a file
s3.upload_file("myfile.tar.gz", "{{ $firstBucket }}", "myfile.tar.gz")

# Download a file
s3.download_file("{{ $firstBucket }}", "myfile.tar.gz", "myfile.tar.gz")</code></pre>
        </div>

        <div id="snippet-laravel" class="snippet-panel hidden">
            <pre class="text-xs font-mono text-slate-300 bg-slate-950/60 p-5 overflow-x-auto"><code>// config/filesystems.php
'disks' => [
    'minio' => [
        'driver'   => 's3',
        'endpoint' => '{{ $endpoint }}',
        'key'      => '{{ $accessKey }}',
        'secret'   => env('MINIO_SECRET_KEY'),
        'region'   => 'us-east-1',
        'bucket'   => '{{ $firstBucket }}',
        'use_path_style_endpoint' => true,
    ],
],

// Usage
Storage::disk('minio')->put('hello.txt', 'Hello world');
$url = Storage::disk('minio')->url('hello.txt');</code></pre>
        </div>

        <div id="snippet-nodejs" class="snippet-panel hidden">
            <pre class="text-xs font-mono text-slate-300 bg-slate-950/60 p-5 overflow-x-auto"><code>import { S3Client, PutObjectCommand } from "@aws-sdk/client-s3";

const s3 = new S3Client({
  endpoint: "{{ $endpoint }}",
  credentials: {
    accessKeyId: "{{ $accessKey }}",
    secretAccessKey: "&lt;your-secret-key&gt;",
  },
  region: "us-east-1",
  forcePathStyle: true,
});

await s3.send(new PutObjectCommand({
  Bucket: "{{ $firstBucket }}",
  Key: "hello.txt",
  Body: "Hello world",
}));</code></pre>
        </div>
    </div>

    {{-- Buckets --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-200">Buckets</h2>
            <button onclick="document.getElementById('new-bucket-form').classList.toggle('hidden')"
                    class="inline-flex items-center gap-1 rounded bg-slate-800 border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                New bucket
            </button>
        </div>

        {{-- New bucket inline form --}}
        <div id="new-bucket-form" class="hidden border-b border-slate-800 px-5 py-4 bg-slate-950/40">
            <div class="flex items-end gap-3">
                <div class="flex-1 space-y-1.5">
                    <label class="text-xs font-medium text-slate-400">Bucket name</label>
                    <input id="new-bucket-name" type="text" placeholder="my-bucket"
                           pattern="[a-z0-9][a-z0-9\-]{1,61}[a-z0-9]"
                           class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    <p class="text-[11px] text-slate-600">Lowercase letters, numbers, hyphens. 3–63 characters.</p>
                </div>
                <button onclick="createBucket()"
                        class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Create
                </button>
                <button onclick="document.getElementById('new-bucket-form').classList.add('hidden')"
                        class="text-sm text-slate-500 hover:text-slate-300">Cancel</button>
            </div>
            <p id="bucket-error" class="hidden mt-2 text-xs text-red-400"></p>
        </div>

        @if ($service->buckets->isEmpty())
            <div class="py-12 text-center">
                <p class="text-sm text-slate-500">No buckets yet. Create one above to start storing files.</p>
            </div>
        @else
            <div id="buckets-list">
                @foreach ($service->buckets as $bucket)
                <div class="flex items-center justify-between px-5 py-3 border-b border-slate-800/60 last:border-0 hover:bg-slate-800/20 transition-colors" id="bucket-row-{{ $bucket->id }}">
                    <div class="flex items-center gap-2.5">
                        <svg class="h-4 w-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375"/></svg>
                        <code class="text-sm font-mono text-slate-200">{{ $bucket->name }}</code>
                    </div>
                    <button onclick="deleteBucket({{ $bucket->id }}, '{{ $bucket->name }}')"
                            class="text-slate-600 hover:text-red-400 transition-colors p-1" title="Delete bucket">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                    </button>
                </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Provision log --}}
    @if ($service->provision_output)
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <button onclick="document.getElementById('provision-log').classList.toggle('hidden')"
                class="w-full flex items-center justify-between px-5 py-3 text-sm text-slate-400 hover:text-slate-200 transition-colors">
            <span class="font-medium">Provision log</span>
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
        </button>
        <div id="provision-log" class="hidden border-t border-slate-800">
            <pre class="text-xs font-mono text-slate-400 bg-slate-950/60 p-5 overflow-x-auto max-h-64 whitespace-pre-wrap">{{ $service->provision_output }}</pre>
        </div>
    </div>
    @endif

    @endif {{-- isActive --}}

</div>

<script>
const CSRF = document.querySelector('meta[name=csrf-token]')?.content;

function copyField(id) {
    const el = document.getElementById(id);
    if (!el) return;
    navigator.clipboard.writeText(el.textContent.trim()).then(() => {
        el.classList.add('text-emerald-400');
        setTimeout(() => el.classList.remove('text-emerald-400'), 1200);
    });
}

function switchTab(name) {
    document.querySelectorAll('.snippet-panel').forEach(p => p.classList.add('hidden'));
    document.querySelectorAll('#snippet-tabs button').forEach(b => {
        b.className = b.className.replace('bg-slate-700 text-slate-100', 'text-slate-400 hover:text-slate-200');
    });
    document.getElementById('snippet-' + name)?.classList.remove('hidden');
    const btn = document.getElementById('tab-' + name);
    if (btn) btn.className = btn.className.replace('text-slate-400 hover:text-slate-200', 'bg-slate-700 text-slate-100');
}

async function createBucket() {
    const name = document.getElementById('new-bucket-name')?.value.trim();
    const errEl = document.getElementById('bucket-error');
    errEl.classList.add('hidden');
    if (!name) return;

    const url = '{{ route('storage.buckets.store', $service) }}';
    try {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
            body: JSON.stringify({ name }),
        });
        const data = await res.json();
        if (!data.ok) { errEl.textContent = data.error || 'Failed.'; errEl.classList.remove('hidden'); return; }
        location.reload();
    } catch (e) {
        errEl.textContent = e.message; errEl.classList.remove('hidden');
    }
}

async function deleteBucket(id, name) {
    if (!confirm(`Delete bucket "${name}"? All objects inside will be permanently removed.`)) return;
    const url = '{{ route('storage.buckets.destroy', [$service, '__ID__']) }}'.replace('__ID__', id);
    try {
        const res = await fetch(url, {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
        });
        const data = await res.json();
        if (data.ok) {
            document.getElementById('bucket-row-' + id)?.remove();
        }
    } catch (e) {
        alert('Error: ' + e.message);
    }
}
</script>
@endsection
