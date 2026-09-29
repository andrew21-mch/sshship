import type { UptimeBucketStatus } from '../api/types';

interface Props {
  buckets: UptimeBucketStatus[];
  bucketMinutes: number;
  since: string;
  className?: string;
}

const COLORS: Record<UptimeBucketStatus, string> = {
  up: 'bg-emerald-500/85',
  down: 'bg-red-500/90',
  unknown: 'bg-slate-700/80',
};

export function UptimeStatusBar({ buckets, bucketMinutes, since, className = '' }: Props) {
  const sinceDate = new Date(since);

  return (
    <div className={className}>
      <div className="flex h-8 overflow-hidden rounded-md border border-[#2a2d33] bg-[#0b0c0e]" role="img" aria-label="24 hour uptime status">
        {buckets.map((status, i) => (
          <div
            key={i}
            className={`min-w-0 flex-1 ${COLORS[status]}`}
            title={`${status} · bucket ${i + 1}`}
          />
        ))}
      </div>
      <div className="mt-1.5 flex justify-between font-mono text-[10px] text-slate-600">
        <span>{sinceDate.toLocaleString(undefined, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })}</span>
        <span>{bucketMinutes}m buckets · 24h</span>
        <span>Now</span>
      </div>
    </div>
  );
}
