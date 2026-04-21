@extends('layouts.app')
@section('title', $ticket->subject)

@section('content')
<div class="w-full space-y-6">
    <div>
        <a href="{{ route('support.index') }}" class="text-sm text-slate-400 hover:text-slate-200">← All tickets</a>
        <div class="mt-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-xs text-slate-500 font-mono">#{{ $ticket->id }}</p>
                <h1 class="text-xl font-semibold text-slate-50 mt-1">{{ $ticket->subject }}</h1>
            </div>
            @if($ticket->isOpen())
                <span class="inline-flex items-center rounded-full border border-emerald-500/40 bg-emerald-500/10 px-3 py-1 text-xs font-semibold text-emerald-300">Open</span>
            @else
                <span class="inline-flex items-center rounded-full border border-slate-700 bg-slate-800/60 px-3 py-1 text-xs font-semibold text-slate-400">Closed</span>
            @endif
        </div>
    </div>

    <div class="space-y-4">
        @foreach($ticket->messages as $msg)
            <div class="rounded-xl border px-4 py-3 {{ $msg->is_staff ? 'border-violet-500/30 bg-violet-500/5' : 'border-slate-800 bg-slate-900/60' }}">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 mb-2">
                    <span>
                        @if($msg->is_staff)
                            <span class="text-violet-300 font-semibold">Support</span>
                        @else
                            <span class="text-slate-300 font-medium">{{ $msg->user?->name ?? 'You' }}</span>
                        @endif
                    </span>
                    <time datetime="{{ $msg->created_at->toIso8601String() }}">{{ $msg->created_at->format('M j, Y g:i A') }}</time>
                </div>
                @if(trim((string) $msg->body) !== '')
                    <div class="text-sm text-slate-200 whitespace-pre-wrap break-words">{{ $msg->body }}</div>
                @endif
                @include('partials.support-message-attachments', [
                    'message' => $msg,
                    'downloadRoute' => 'support.attachments.download',
                    'downloadRouteParams' => [$ticket],
                ])
            </div>
        @endforeach
    </div>

    @if($ticket->isOpen())
        <form method="POST" action="{{ route('support.reply', $ticket) }}" enctype="multipart/form-data" class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-3">
            @csrf
            <label class="block text-xs font-medium text-slate-300" for="body">Reply</label>
            <textarea id="body" name="body" rows="5"
                      class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-200 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition resize-y"
                      placeholder="Add a message…">{{ old('body') }}</textarea>
            @error('body')
                <p class="text-xs text-red-400">{{ $message }}</p>
            @enderror
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="reply_attachments">Attachments</label>
                <input id="reply_attachments" name="attachments[]" type="file" multiple
                       class="block w-full text-sm text-slate-300 file:mr-4 file:rounded-lg file:border-0 file:bg-slate-800 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-slate-200 hover:file:bg-slate-700">
                <p class="text-[11px] text-slate-500">Up to {{ \App\Services\SupportTicketAttachmentService::MAX_FILES }} files, {{ \App\Services\SupportTicketAttachmentService::MAX_KB / 1024 }}MB each.</p>
                @error('attachments')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
                @error('attachments.*')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit"
                    class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Send reply
            </button>
        </form>
    @else
        <p class="text-sm text-slate-500">This ticket is closed. If you need more help, open a new ticket.</p>
    @endif
</div>
@endsection
