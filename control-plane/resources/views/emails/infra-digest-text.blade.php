@php $name = isset($recipientName) ? trim((string) $recipientName) : ''; @endphp
Hello {{ $name !== '' ? $name : 'there' }},

Infra alerts summary — sshship.cloud
Generated: {{ $generatedAt }}

@foreach($items as $item)
@php
  $server = (string) ($item['server'] ?? 'Server');
  $kind = strtoupper((string) ($item['kind'] ?? 'infra'));
  $lines = (array) ($item['lines'] ?? []);
@endphp
{{ $kind }} — {{ $server }}
@foreach($lines as $ln)
  {{ trim(str_replace(['**','`'], '', (string) $ln)) }}
@endforeach

@endforeach

