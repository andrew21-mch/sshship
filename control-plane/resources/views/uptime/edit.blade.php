@extends('layouts.app')

@section('title', 'Edit uptime check')
@section('description', 'Update an HTTP or TCP uptime check.')

@section('breadcrumb')
    <a href="{{ route('uptime.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Uptime</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <a href="{{ route('uptime.show', $check) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">{{ $check->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Edit</span>
@endsection

@section('content')
<div class="max-w-2xl space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">Edit uptime check</h1>
        <p class="mt-1 text-sm text-slate-400">{{ $check->name }}</p>
    </div>

    @if (session('status'))
        <div class="panel border-sky-500/25 bg-sky-500/5 px-4 py-3 text-sm text-sky-100">
            {{ session('status') }}
        </div>
    @endif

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

    @include('uptime._form', [
        'check' => $check,
        'servers' => $servers,
        'formAction' => route('uptime.update', $check),
        'submitLabel' => 'Save changes',
        'cancelUrl' => route('uptime.show', $check),
    ])

    <div class="rounded-xl border border-red-900/40 bg-red-950/20 p-5">
        <h2 class="text-sm font-semibold text-red-200">Delete uptime check</h2>
        <p class="mt-1 text-xs text-red-300/80">
            Removes this check, its results, and incident history. Status pages that linked it will drop it from the list.
        </p>
        <form method="POST" action="{{ route('uptime.destroy', $check) }}" class="mt-4"
              onsubmit="return confirm('Delete this uptime check permanently?');">
            @csrf
            @method('DELETE')
            <button type="submit"
                    class="rounded-lg border border-red-800 bg-red-950/50 px-4 py-2 text-sm font-semibold text-red-200 hover:bg-red-950 transition-colors">
                Delete check
            </button>
        </form>
    </div>
</div>
@endsection
