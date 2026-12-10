@php $name = isset($recipientName) ? trim((string) $recipientName) : ''; @endphp
Hello {{ $name !== '' ? $name : 'there' }},

Alerts summary — {{ config('stackpilot.brand_host') }}
Generated: {{ $generatedAt }}

@foreach($items as $item)
@php
  $server = (string) ($item['server'] ?? 'Server');
  $kind = strtoupper((string) ($item['kind'] ?? 'alert'));
  $lines = (array) ($item['lines'] ?? []);
@endphp
{{ $kind }} — {{ $server }}
@foreach($lines as $ln)
  {{ trim(str_replace(['**','`'], '', (string) $ln)) }}
@endforeach

@endforeach

Non-critical alerts are grouped. Critical issues still notify immediately.
