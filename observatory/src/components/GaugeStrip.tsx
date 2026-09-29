import { usageColor } from '../lib/colors';

interface Props {
  cpu: number;
  ram: number;
  disk: number;
}

function Gauge({ label, value }: { label: string; value: number }) {
  return (
    <div className="rounded-lg border border-slate-800/80 bg-slate-950/40 p-3">
      <div className="text-[0.72rem] font-medium uppercase tracking-wide text-slate-500">{label}</div>
      <div className="font-display mt-1 text-2xl font-bold tracking-tight text-slate-50">{value.toFixed(1)}%</div>
      <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-800">
        <span
          className="block h-full rounded-full transition-[width] duration-300 ease-out"
          style={{ width: `${Math.min(value, 100)}%`, background: usageColor(value) }}
        />
      </div>
    </div>
  );
}

export function GaugeStrip({ cpu, ram, disk }: Props) {
  return (
    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
      <Gauge label="CPU" value={cpu} />
      <Gauge label="RAM" value={ram} />
      <Gauge label="Disk" value={disk} />
    </div>
  );
}
