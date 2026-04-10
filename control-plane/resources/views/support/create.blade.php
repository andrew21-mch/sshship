@extends('layouts.app')
@section('title', 'New ticket')

@section('content')
<div class="w-full space-y-6">
    <div>
        <a href="{{ route('support.index') }}" class="text-sm text-slate-400 hover:text-slate-200">← Back to tickets</a>
        <h1 class="mt-4 text-xl font-semibold text-slate-50">New support ticket</h1>
        <p class="mt-1 text-sm text-slate-500">Describe the issue — include server or project names if relevant. You can attach logs, screenshots, or exports.</p>
    </div>

    <form method="POST" action="{{ route('support.store') }}" enctype="multipart/form-data" class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
        @csrf
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="subject">Subject</label>
            <input id="subject" name="subject" type="text" value="{{ old('subject') }}" required maxlength="255"
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
            @error('subject')
                <p class="text-xs text-red-400">{{ $message }}</p>
            @enderror
        </div>
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="body">Message</label>
            <textarea id="body" name="body" rows="10"
                      class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-200 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition resize-y min-h-[200px]"
                      placeholder="What happened? What did you expect?">{{ old('body') }}</textarea>
            @error('body')
                <p class="text-xs text-red-400">{{ $message }}</p>
            @enderror
        </div>
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="attachments">Attachments <span class="text-slate-500 font-normal">(optional, up to {{ \App\Services\SupportTicketAttachmentService::MAX_FILES }})</span></label>
            <input id="attachments" name="attachments[]" type="file" multiple
                   class="block w-full text-sm text-slate-300 file:mr-4 file:rounded-lg file:border-0 file:bg-slate-800 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-slate-200 hover:file:bg-slate-700">
            <p class="text-[11px] text-slate-500">
                Max {{ \App\Services\SupportTicketAttachmentService::MAX_KB / 1024 }}MB per file. Types: PDF, images, zip, text/log, Office, config, certs, and common dev formats.
                Add a message above, or send files only.
            </p>
            @error('attachments')
                <p class="text-xs text-red-400">{{ $message }}</p>
            @enderror
            @error('attachments.*')
                <p class="text-xs text-red-400">{{ $message }}</p>
            @enderror
        </div>
        <div class="flex items-center gap-3 pt-2">
            <button type="submit"
                    class="rounded-lg bg-emerald-500 px-5 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Submit ticket
            </button>
            <a href="{{ route('support.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Cancel</a>
        </div>
    </form>
</div>
@endsection
