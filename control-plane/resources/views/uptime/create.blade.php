@extends('layouts.app')

@section('title', 'New uptime check')
@section('description', 'Create an HTTP or TCP uptime check.')

@section('breadcrumb')
    <a href="{{ route('uptime.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Uptime</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">New check</span>
@endsection

@section('content')
<div class="max-w-2xl space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">New uptime check</h1>
        <p class="mt-1 text-sm text-slate-400">
            Pick HTTP or TCP, attach a server when you can, and we’ll open an incident after consecutive failures.
        </p>
    </div>

    @if ($errors->any())
        <div class="panel border-amber-500/25 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
            <p class="font-medium">Fix the following:</p>
            <ul class="mt-2 list-disc pl-5 space-y-1 text-amber-100/90">
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($servers->isEmpty())
        <div class="panel border-sky-500/25 bg-sky-500/5 px-4 py-3 text-sm text-slate-300">
            No servers yet. You can still create a check, but attaching a server later makes probes more reliable.
            <a href="{{ route('servers.create') }}" class="text-sky-400 hover:text-sky-300 ml-1">Add a server →</a>
        </div>
    @endif

    @include('uptime._form', [
        'check' => null,
        'servers' => $servers,
        'type' => $type,
        'serverId' => $serverId,
        'formAction' => route('uptime.store'),
        'submitLabel' => 'Create check',
        'cancelUrl' => route('uptime.index'),
    ])
</div>
@endsection
