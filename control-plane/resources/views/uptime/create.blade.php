@extends('layouts.app')

@section('title', 'New uptime check')

@section('content')
<div class="max-w-2xl space-y-6">
    <div>
        <h1 class="text-2xl font-semibold text-slate-100">New uptime check</h1>
        <p class="mt-1 text-sm text-slate-400">Create an HTTP or TCP check. Incidents open after consecutive failures.</p>
    </div>

    @if ($errors->any())
        <div class="rounded-xl border border-amber-500/20 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">
            <p class="font-medium">Fix the following:</p>
            <ul class="mt-2 list-disc pl-5 space-y-1 text-amber-100/90">
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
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
