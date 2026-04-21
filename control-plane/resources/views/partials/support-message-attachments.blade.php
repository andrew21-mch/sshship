@if($message->attachments->isNotEmpty())
    <ul class="mt-3 space-y-1.5 border-t border-slate-800/80 pt-3">
        @foreach($message->attachments as $att)
            <li class="flex flex-wrap items-center gap-2 text-xs">
                <svg class="h-3.5 w-3.5 shrink-0 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m6.364-6.364l-3.293 3.293a1 1 0 01-1.414-1.414l3.293-3.293a1 1 0 011.414 1.414z"/>
                </svg>
                @php
                    $href = null;
                    if (isset($downloadUrl) && is_callable($downloadUrl)) {
                        $href = $downloadUrl($att);
                    } elseif (isset($downloadRoute) && is_string($downloadRoute) && $downloadRoute !== '') {
                        $base = isset($downloadRouteParams) && is_array($downloadRouteParams) ? $downloadRouteParams : [];
                        $href = route($downloadRoute, array_merge($base, [$att]));
                    } else {
                        $href = '#';
                    }
                @endphp
                <a href="{{ $href }}"
                   class="text-emerald-400 hover:text-emerald-300 font-medium truncate max-w-[min(100%,28rem)]">
                    {{ $att->original_filename }}
                </a>
                <span class="text-slate-600">{{ $att->humanSize() }}</span>
            </li>
        @endforeach
    </ul>
@endif
