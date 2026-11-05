/** Coerce API metric values (numbers or numeric strings) for display. */
export function asMetricNumber(value: unknown): number | null {
  if (typeof value === 'number' && Number.isFinite(value)) return value;
  if (typeof value === 'string' && value.trim() !== '') {
    const n = Number(value);
    if (Number.isFinite(n)) return n;
  }
  return null;
}

export function formatPct(value: unknown, digits = 0): string {
  const n = asMetricNumber(value);
  return n == null ? '—' : n.toFixed(digits);
}

export function usageColor(pct: number | unknown): string {
  const n = asMetricNumber(pct) ?? 0;
  if (n >= 85) return '#ef4444';
  if (n >= 60) return '#f59e0b';
  return '#22c55e';
}
