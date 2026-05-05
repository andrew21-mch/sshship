@php $name = isset($recipientName) ? trim((string) $recipientName) : ''; @endphp
Hello {{ $name !== '' ? $name : 'there' }},

sshship weekly report

Range: {{ $report['range']['since'] ?? '' }} → {{ $report['range']['until'] ?? '' }}

Deployments:
- Success: {{ $report['deployments']['success'] ?? 0 }}
- Failed : {{ $report['deployments']['failed'] ?? 0 }}

Monitoring:
- Open uptime incidents: {{ $report['monitoring']['open_incidents'] ?? 0 }}
- Alerts triggered     : {{ $report['monitoring']['alerts_triggered'] ?? 0 }}
- Peak CPU (hourly max): {{ is_numeric($report['monitoring']['cpu_peak_hourly_max'] ?? null) ? round((float) $report['monitoring']['cpu_peak_hourly_max'], 1).'%' : 'n/a' }}

Open dashboard: {{ $report['links']['dashboard'] ?? url('/dashboard') }}

