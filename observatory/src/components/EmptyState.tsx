import type { ReactNode } from 'react';

interface Props {
  title: string;
  description: string;
  action?: ReactNode;
  accent?: 'sky' | 'emerald' | 'amber' | 'fuchsia';
}

const ACCENT = {
  sky: 'from-sky-500/25 via-sky-500/5 to-transparent',
  emerald: 'from-emerald-500/25 via-emerald-500/5 to-transparent',
  amber: 'from-amber-500/25 via-amber-500/5 to-transparent',
  fuchsia: 'from-fuchsia-500/25 via-fuchsia-500/5 to-transparent',
} as const;

export function EmptyState({ title, description, action, accent = 'sky' }: Props) {
  return (
    <div className="relative overflow-hidden rounded-lg border border-dashed border-[#2a2d33] bg-[#0b0c0e]/50 px-4 py-8 text-center">
      <div
        className={`pointer-events-none absolute inset-x-0 top-0 h-24 bg-gradient-to-b ${ACCENT[accent]}`}
        aria-hidden
      />
      <div className="relative mx-auto mb-3 flex h-10 w-10 items-center justify-center rounded-full border border-[#2a2d33] bg-[#111214]">
        <span className="h-2 w-2 rounded-full bg-sky-400/80 shadow-[0_0_12px_rgba(56,189,248,0.6)]" />
      </div>
      <p className="relative m-0 text-sm font-medium text-slate-200">{title}</p>
      <p className="relative m-0 mt-1 text-xs text-slate-500">{description}</p>
      {action ? <div className="relative mt-4 flex justify-center">{action}</div> : null}
    </div>
  );
}
