@extends('layouts.app')
@section('title', 'Ticket #'.$ticket->id)

@section('content')
<div class="w-full space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('admin.support-tickets.index') }}" class="text-sm text-slate-400 hover:text-slate-200">← All tickets</a>
            <h1 class="mt-3 text-xl font-semibold text-slate-50 font-mono">#{{ $ticket->id }}</h1>
            <p class="mt-1 text-sm text-slate-400">{{ $ticket->subject }}</p>
            <p class="mt-2 text-xs text-slate-500">
                User: <a href="{{ route('admin.users.show', $ticket->user_id) }}" class="text-emerald-400 hover:text-emerald-300">{{ $ticket->user?->email }}</a>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($ticket->isOpen())
                <form method="POST" action="{{ route('admin.support-tickets.close', $ticket) }}">
                    @csrf
                    <button type="submit"
                            class="rounded-lg border border-slate-600 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                        Close ticket
                    </button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.support-tickets.reopen', $ticket) }}">
                    @csrf
                    <button type="submit"
                            class="rounded-lg border border-emerald-600/50 bg-emerald-500/10 px-4 py-2 text-xs font-semibold text-emerald-300 hover:bg-emerald-500/20 transition-colors">
                        Reopen
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
        <form method="POST" action="{{ route('admin.support-tickets.meta', $ticket) }}" class="grid md:grid-cols-3 gap-4 items-end">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Priority</label>
                <select name="priority" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200">
                    @foreach(\App\Models\SupportTicket::PRIORITIES as $p)
                        <option value="{{ $p }}" @selected(($ticket->priority ?? 'normal') === $p)>{{ ucfirst($p) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Assignee</label>
                <select name="assigned_to_user_id" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200">
                    <option value="">Unassigned</option>
                    @foreach(($admins ?? []) as $a)
                        <option value="{{ $a->id }}" @selected((int) ($ticket->assigned_to_user_id ?? 0) === (int) $a->id)>{{ $a->email }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit"
                    class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Update
            </button>
        </form>
        <div class="mt-3 text-xs text-slate-500 flex flex-wrap gap-4">
            <span>Status: <span class="text-slate-300 font-medium">{{ $ticket->status }}</span></span>
            @if($ticket->closed_at)
                <span>Closed: <span class="text-slate-300 font-medium">{{ $ticket->closed_at->toDayDateTimeString() }}</span></span>
            @endif
            @if($ticket->last_staff_message_at)
                <span>Last staff reply: <span class="text-slate-300 font-medium">{{ $ticket->last_staff_message_at->diffForHumans() }}</span></span>
            @endif
        </div>
    </div>

    <div class="space-y-4">
        @foreach($ticket->messages as $msg)
            <div class="rounded-xl border px-4 py-3 {{ $msg->is_staff ? 'border-violet-500/30 bg-violet-500/5' : 'border-slate-800 bg-slate-900/60' }}">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 mb-2">
                    <span>
                        @if($msg->is_staff)
                            <span class="text-violet-300 font-semibold">Staff</span>
                            <span class="text-slate-500">({{ $msg->user?->email }})</span>
                            @if($msg->is_internal)
                                <span class="ml-2 inline-flex rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold text-amber-200">Internal</span>
                            @endif
                        @else
                            <span class="text-slate-300 font-medium">User</span>
                        @endif
                    </span>
                    <time datetime="{{ $msg->created_at->toIso8601String() }}">{{ $msg->created_at->format('M j, Y g:i A') }}</time>
                </div>
                @if(trim((string) $msg->body) !== '')
                    <div class="text-sm text-slate-200 whitespace-pre-wrap break-words">{{ $msg->body }}</div>
                @endif
                @include('partials.support-message-attachments', [
                    'message' => $msg,
                    'downloadRoute' => 'admin.support-tickets.attachments.download',
                    'downloadRouteParams' => [$ticket],
                ])
            </div>
        @endforeach
    </div>

    @if($ticket->isOpen())
        <form method="POST" action="{{ route('admin.support-tickets.reply', $ticket) }}" enctype="multipart/form-data" class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-3">
            @csrf
            <div class="flex items-center justify-between gap-3">
                <label class="block text-xs font-medium text-slate-300" for="body">Staff reply</label>
                <label class="inline-flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" name="internal" value="1" class="rounded border-slate-700 bg-slate-950 text-amber-500 focus:ring-amber-500/30">
                    Internal note (not visible to user)
                </label>
            </div>
            @if(!empty($canned) && count($canned) > 0)
                <div class="flex flex-wrap items-end gap-2">
                    <div class="w-full sm:w-80">
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">Insert canned reply</label>
                        <select id="canned-reply" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200">
                            <option value="">Select…</option>
                            @foreach($canned as $r)
                                <option value="{{ $r->id }}">{{ $r->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="button" onclick="insertCannedReply()"
                            class="rounded-lg border border-slate-700 bg-slate-800/60 px-3 py-2 text-xs font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                        Insert
                    </button>
                    <a href="{{ route('admin.support-canned.index') }}" class="text-xs text-emerald-400 hover:text-emerald-300">
                        Manage canned replies →
                    </a>
                </div>
            @endif
            <textarea id="body" name="body" rows="6"
                      class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-200 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition resize-y"
                      placeholder="Reply to the user…">{{ old('body') }}</textarea>
            @error('body')
                <p class="text-xs text-red-400">{{ $message }}</p>
            @enderror
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="staff_attachments">Attachments</label>
                <input id="staff_attachments" name="attachments[]" type="file" multiple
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
    @endif
</div>
@if(!empty($canned) && count($canned) > 0)
<script>
const CANNED = @json(collect($canned)->keyBy('id')->map(fn($r) => ['title' => $r->title, 'body' => $r->body])->all());
function insertCannedReply() {
  const sel = document.getElementById('canned-reply');
  const id = sel?.value;
  if (!id || !CANNED[id]) return;
  const ta = document.getElementById('body');
  if (!ta) return;
  const block = CANNED[id].body || '';
  const prefix = (ta.value || '').trim() ? (ta.value.replace(/\s*$/, '') + "\n\n") : '';
  ta.value = prefix + block;
  ta.focus();
}
</script>
@endif
@endsection
