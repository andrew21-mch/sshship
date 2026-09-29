import type { EChartsOption } from 'echarts';
import { useMemo } from 'react';
import type { MetricPoint } from '../api/types';
import { LazyECharts } from './LazyECharts';

interface Props {
  points: MetricPoint[];
  height?: number;
  /** When set, render a single series (Grafana stat panel sparkline). */
  metric?: 'cpu' | 'ram' | 'disk';
}

const COLORS = { cpu: '#22c55e', ram: '#38bdf8', disk: '#f59e0b' };

export function MiniSparkline({ points, height = 56, metric }: Props) {
  const option = useMemo((): EChartsOption => {
    if (!points.length) return {};
    const series =
      metric != null
        ? [
            {
              type: 'line' as const,
              data: points.map((p) => (metric === 'cpu' ? p.cpu : metric === 'ram' ? p.ram_pct : p.disk_pct)),
              smooth: true,
              showSymbol: false,
              lineStyle: { width: 2, color: COLORS[metric] },
              areaStyle: { color: `${COLORS[metric]}22` },
            },
          ]
        : [
            {
              type: 'line' as const,
              data: points.map((p) => p.cpu),
              smooth: true,
              showSymbol: false,
              lineStyle: { width: 2, color: '#22c55e' },
              areaStyle: { color: 'rgba(34,197,94,0.12)' },
            },
            {
              type: 'line' as const,
              data: points.map((p) => p.ram_pct),
              smooth: true,
              showSymbol: false,
              lineStyle: { width: 1.5, color: '#38bdf8' },
            },
          ];

    return {
      animation: true,
      animationDuration: 450,
      animationDurationUpdate: 300,
      grid: { left: 0, right: 0, top: 4, bottom: 0 },
      xAxis: { type: 'category', show: false, data: points.map((p) => p.ts) },
      yAxis: { type: 'value', min: 0, max: metric === 'disk' || metric === 'ram' || metric === 'cpu' || !metric ? 100 : undefined, show: false },
      series,
    };
  }, [points, metric]);

  if (!points.length) {
    return (
      <div className="flex items-center justify-center text-xs text-slate-600" style={{ height }}>
        No data yet
      </div>
    );
  }

  return (
    <LazyECharts
      option={option}
      style={{ height, width: '100%' }}
      opts={{ renderer: 'canvas' }}
      notMerge={false}
      lazyUpdate
    />
  );
}
