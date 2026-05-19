@extends('layouts.app')

@section('title', 'Edit uptime check')

@section('content')
<div class="max-w-2xl space-y-6">
    <div>
        <h1 class="text-2xl font-semibold text-slate-100">Edit uptime check</h1>
        <p class="mt-1 text-sm text-slate-400 font-mono">{{ $check->name }}</p>
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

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
        'check' => $check,
        'servers' => $servers,
        'formAction' => route('uptime.update', $check),
        'submitLabel' => 'Save changes',
        'cancelUrl' => route('uptime.show', $check),
    ])

    <div class="rounded-xl border border-red-900/40 bg-red-950/20 p-5">
        <h2 class="text-sm font-semibold text-red-200">Delete uptime check</h2>
        <p class="mt-1 text-xs text-red-300/80">
            Permanently removes this check, its results, and incident history. Status pages that linked this check will drop it from the list.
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
