import type { ReactNode } from 'react';

export type PanelAccent = 'cpu' | 'ram' | 'disk' | 'io' | 'neutral' | 'compare';

const ACCENT: Record<PanelAccent, string> = {
  cpu: 'from-emerald-500/90 via-emerald-500/40 to-transparent',
  ram: 'from-sky-500/90 via-sky-500/40 to-transparent',
  disk: 'from-amber-500/90 via-amber-500/40 to-transparent',
  io: 'from-fuchsia-500/90 via-fuchsia-500/40 to-transparent',
  compare: 'from-violet-500/90 via-violet-500/40 to-transparent',
  neutral: 'from-slate-500/70 via-slate-500/30 to-transparent',
};

interface Props {
  title: string;
  subtitle?: string;
  accent?: PanelAccent;
  menu?: ReactNode;
  actions?: ReactNode;
  className?: string;
  children: ReactNode;
  noPadding?: boolean;
}

export function DashboardPanel({
  title,
  subtitle,
  accent = 'neutral',
  menu,
  actions,
  className = '',
  children,
  noPadding = false,
}: Props) {
  return (
    <section
      className={`dashboard-panel relative overflow-hidden rounded-lg border border-[#2a2d33] bg-[#111214]/90 ${className}`}
    >
      <div
        className={`pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r ${ACCENT[accent]}`}
        aria-hidden
      />
      <header className="flex items-start justify-between gap-2 border-b border-[#2a2d33]/80 px-3 py-2.5 sm:px-4">
        <div className="min-w-0">
          <h2 className="m-0 truncate text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-400">
            {title}
          </h2>
          {subtitle ? <p className="m-0 mt-0.5 truncate text-[11px] text-slate-500">{subtitle}</p> : null}
        </div>
        <div className="flex shrink-0 items-center gap-1">
          {actions}
          {menu ?? (
            <button
              type="button"
              className="rounded px-1.5 py-0.5 text-sm leading-none text-slate-600 transition-colors hover:bg-[#1a1c20] hover:text-slate-400"
              aria-label="Panel menu"
              tabIndex={-1}
            >
              ⋮
            </button>
          )}
        </div>
      </header>
      <div className={noPadding ? '' : 'px-3 py-3 sm:px-4 sm:py-4'}>{children}</div>
    </section>
  );
}
