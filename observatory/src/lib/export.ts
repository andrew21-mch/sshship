import type { MetricPoint, MetricRange } from '../api/types';

export function downloadMetricsCsv(
  points: MetricPoint[],
  opts: { serverRef: string | number; range: MetricRange; filename?: string },
): void {
  const header = [
    'ts',
    'cpu',
    'ram_pct',
    'disk_pct',
    'load',
    'net_rx_kbps',
    'net_tx_kbps',
    'disk_read_kbps',
    'disk_write_kbps',
  ];
  const lines = [header.join(',')];
  for (const p of points) {
    lines.push(
      [
        p.ts,
        p.cpu,
        p.ram_pct,
        p.disk_pct,
        p.load ?? '',
        p.net_rx_kbps ?? '',
        p.net_tx_kbps ?? '',
        p.disk_read_kbps ?? '',
        p.disk_write_kbps ?? '',
      ]
        .map((v) => {
          const s = String(v ?? '');
          return s.includes(',') || s.includes('"') ? `"${s.replace(/"/g, '""')}"` : s;
        })
        .join(','),
    );
  }
  const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = opts.filename ?? `server-${opts.serverRef}-metrics-${opts.range}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

export async function copyShareableUrl(): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(window.location.href);
    return true;
  } catch {
    return false;
  }
}
