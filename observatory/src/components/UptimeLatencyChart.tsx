import type { EChartsOption } from 'echarts';
import { useMemo } from 'react';
import { ensureObservatoryTheme } from '../lib/echartsTheme';
import { DashboardPanel } from './DashboardPanel';
import { LazyECharts } from './LazyECharts';

interface Props {
  since: string;
  bucketMinutes: number;
  buckets: (number | null)[];
  loading?: boolean;
}

export function UptimeLatencyChart({ since, bucketMinutes, buckets, loading }: Props) {
  const option = useMemo((): EChartsOption => {
    ensureObservatoryTheme();
    const start = new Date(since).getTime();
    const data = buckets.map((ms, i) => {
      const t = start + i * bucketMinutes * 60 * 1000;
      return [t, ms ?? null];
    });

    return {
      animation: false,
      grid: { left: 48, right: 16, top: 24, bottom: 48 },
      tooltip: {
        trigger: 'axis',
        valueFormatter: (v) => (v == null || v === '' ? '—' : `${v} ms`),
      },
      xAxis: {
        type: 'time',
        axisLine: { lineStyle: { color: '#2a2d33' } },
        axisLabel: { color: '#64748b', fontSize: 10 },
      },
      yAxis: {
        type: 'value',
        name: 'ms',
        nameTextStyle: { color: '#64748b', fontSize: 10 },
        axisLine: { show: false },
        splitLine: { lineStyle: { color: '#1e2126' } },
        axisLabel: { color: '#64748b', fontSize: 10 },
      },
      series: [
        {
          name: 'Latency',
          type: 'line',
          showSymbol: false,
          connectNulls: false,
          lineStyle: { width: 2, color: '#38bdf8' },
          areaStyle: { color: 'rgba(56, 189, 248, 0.08)' },
          data,
        },
      ],
    };
  }, [since, bucketMinutes, buckets]);

  return (
    <DashboardPanel title="Latency" subtitle="24h · 30m avg" accent="ram">
      {loading ? (
        <div className="h-[220px] animate-pulse rounded bg-[#15171a]" />
      ) : (
        <LazyECharts option={option} style={{ height: 220, width: '100%' }} notMerge lazyUpdate />
      )}
    </DashboardPanel>
  );
}
