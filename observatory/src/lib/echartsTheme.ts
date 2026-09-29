import { registerTheme } from 'echarts/core';

let registered = false;

/** Grafana-inspired dark theme for ECharts (register once). */
export function ensureObservatoryTheme(): void {
  if (registered) return;
  registered = true;

  registerTheme('observatory-dark', {
    color: ['#22c55e', '#38bdf8', '#f59e0b', '#d946ef', '#a855f7', '#22d3ee', '#06b6d4'],
    backgroundColor: 'transparent',
    textStyle: { color: '#94a3b8', fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif' },
    categoryAxis: {
      axisLine: { lineStyle: { color: '#2a2d33' } },
      axisLabel: { color: '#64748b' },
      splitLine: { lineStyle: { color: 'rgba(148,163,184,0.06)' } },
    },
    valueAxis: {
      axisLine: { lineStyle: { color: '#2a2d33' } },
      axisLabel: { color: '#64748b' },
      splitLine: { lineStyle: { color: 'rgba(148,163,184,0.08)' } },
    },
    line: { symbol: 'none' },
  });
}
