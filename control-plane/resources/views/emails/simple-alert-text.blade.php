@php $name = isset($recipientName) ? trim((string) $recipientName) : ''; @endphp
Hello {{ $name !== '' ? $name : 'there' }},

{{ $title ?? 'Alert' }}

{{ trim((string) ($body ?? '')) }}

@if(!empty($link))
Open:
{{ $link }}
@endif

