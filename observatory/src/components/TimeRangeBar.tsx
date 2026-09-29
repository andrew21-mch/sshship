import type { MetricRange } from '../api/types';

const RANGES: { id: MetricRange; label: string }[] = [
  { id: '1h', label: 'Last 1h' },
  { id: '6h', label: 'Last 6h' },
  { id: '24h', label: 'Last 24h' },
  { id: '7d', label: 'Last 7d' },
  { id: '30d', label: 'Last 30d' },
];

interface Props {
  value: MetricRange;
  onChange: (range: MetricRange) => void;
  compact?: boolean;
}

export function TimeRangeBar({ value, onChange, compact = false }: Props) {
  return (
    <div
      className="inline-flex flex-wrap items-center gap-0.5 rounded-md border border-[#2a2d33] bg-[#0b0c0e]/90 p-0.5"
      role="group"
      aria-label="Time range"
    >
      {RANGES.map((r) => {
        const active = value === r.id;
        return (
          <button
            key={r.id}
            type="button"
            className={`rounded px-2 py-1 text-xs font-medium transition-colors ${
              active
                ? 'bg-[#1f2937] text-sky-300 shadow-inner ring-1 ring-sky-500/25'
                : 'text-slate-500 hover:bg-[#15171a] hover:text-slate-300'
            }`}
            onClick={() => onChange(r.id)}
            aria-pressed={active}
          >
            {compact ? r.id : r.label}
          </button>
        );
      })}
    </div>
  );
}
