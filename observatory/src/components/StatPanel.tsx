import type { ReactNode } from 'react';
import { usageColor } from '../lib/colors';
import { DashboardPanel, type PanelAccent } from './DashboardPanel';

interface Props {
  title: string;
  value: number | string;
  unit?: string;
  subtitle?: string;
  accent?: PanelAccent;
  sparkline?: ReactNode;
  deltaLabel?: string;
  /** When set, tints the value using Prometheus-style thresholds (0–100). */
  thresholdPct?: number;
}

export function StatPanel({
  title,
  value,
  unit,
  subtitle,
  accent = 'neutral',
  sparkline,
  deltaLabel,
  thresholdPct,
}: Props) {
  const display =
    typeof value === 'number'
      ? Number.isInteger(value)
        ? String(value)
        : value.toFixed(1)
      : value;

  const valueColor =
    thresholdPct != null ? usageColor(thresholdPct) : undefined;

  return (
    <DashboardPanel title={title} subtitle={subtitle} accent={accent} noPadding>
      <div className="px-3 py-3 sm:px-4">
        <div className="flex items-end justify-between gap-3">
          <div>
            <div className="font-mono text-3xl font-semibold tabular-nums tracking-tight text-slate-50" style={valueColor ? { color: valueColor } : undefined}>
              {display}
              {unit ? (
                <span className="ml-1 text-base font-medium text-slate-500">{unit}</span>
              ) : null}
            </div>
            {deltaLabel ? (
              <p className="m-0 mt-1 text-[11px] text-slate-500">{deltaLabel}</p>
            ) : null}
          </div>
          {thresholdPct != null ? (
            <div className="hidden w-20 sm:block">
              <div className="h-1.5 overflow-hidden rounded-full bg-[#1a1c20]">
                <span
                  className="block h-full rounded-full transition-[width] duration-500 ease-out"
                  style={{
                    width: `${Math.min(thresholdPct, 100)}%`,
                    background: usageColor(thresholdPct),
                  }}
                />
              </div>
            </div>
          ) : null}
        </div>
        {sparkline ? <div className="mt-3 border-t border-[#2a2d33]/60 pt-2">{sparkline}</div> : null}
      </div>
    </DashboardPanel>
  );
}
