import type { EChartsOption } from 'echarts';
import type { ECharts } from 'echarts';
import { useMemo, useState } from 'react';
import type { ChartAnnotation, MetricPoint } from '../api/types';
import { registerChartGroup } from '../lib/chartConnect';
import { ensureObservatoryTheme } from '../lib/echartsTheme';
import { ChartFullscreenModal } from './ChartFullscreenModal';
import { DashboardPanel, type PanelAccent } from './DashboardPanel';
import { LazyECharts } from './LazyECharts';
import { ChartSkeleton } from './Skeleton';

interface Props {
  title: string;
  subtitle?: string;
  points: MetricPoint[];
  series: 'utilization' | 'io';
  annotations?: ChartAnnotation[];
  height?: number;
  loading?: boolean;
  enableDataZoom?: boolean;
  enableToolbox?: boolean;
  enableFullscreen?: boolean;
  chartGroup?: string;
  accent?: PanelAccent;
}

function formatTs(ts: string): string {
  const d = new Date(ts);
  if (Number.isNaN(d.getTime())) return ts;
  return d.toLocaleString(undefined, {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function nearestCategoryLabel(points: MetricPoint[], labels: string[], ts: string): string | null {
  if (!points.length || points.length !== labels.length) return null;
  const t = new Date(ts).getTime();
  if (Number.isNaN(t)) return null;
  let best = 0;
  let bestDiff = Infinity;
  for (let i = 0; i < points.length; i++) {
    const d = Math.abs(new Date(points[i].ts).getTime() - t);
    if (d < bestDiff) {
      bestDiff = d;
      best = i;
    }
  }
  return labels[best] ?? null;
}

function annotationLineColor(a: ChartAnnotation): string {
  if (a.kind === 'deploy') {
    return a.status === 'failed' ? '#f87171' : '#38bdf8';
  }
  return a.status === 'critical' ? '#f87171' : '#fbbf24';
}

function buildMarkLine(points: MetricPoint[], labels: string[], annotations: ChartAnnotation[]) {
  if (!annotations.length || !points.length) return undefined;

  const data: {
    name: string;
    xAxis: string;
    label: { formatter: string; color: string };
    lineStyle: { color: string; type: 'solid' | 'dashed'; width: number; opacity: number };
  }[] = [];

  for (const a of annotations) {
    const x = nearestCategoryLabel(points, labels, a.ts);
    if (!x) continue;
    data.push({
      name: a.detail ? `${a.label}: ${a.detail}` : a.label,
      xAxis: x,
      label: {
        formatter: a.label,
        color: annotationLineColor(a),
      },
      lineStyle: {
        color: annotationLineColor(a),
        type: a.kind === 'deploy' ? 'solid' : 'dashed',
        width: 1.5,
        opacity: 0.85,
      },
    });
  }

  if (!data.length) return undefined;

  return {
    silent: true,
    symbol: 'none' as const,
    animation: false,
    label: {
      show: true,
      position: 'insideEndTop' as const,
      fontSize: 10,
      distance: 4,
    },
    data,
  };
}

function axisTooltipFormatter(params: unknown): string {
  if (!Array.isArray(params) || !params.length) return '';
  const axis = String((params[0] as { axisValue?: string }).axisValue ?? '');
  const rows = params.map((p) => {
    const item = p as { marker?: string; seriesName?: string; value?: number | string };
    const val = item.value;
    const formatted = typeof val === 'number' ? (Number.isInteger(val) ? val : val.toFixed(1)) : val;
    return `${item.marker ?? ''} ${item.seriesName ?? ''}: <span style="font-weight:600;color:#f1f5f9;font-family:ui-monospace,monospace">${formatted}</span>`;
  });
  return `<div style="font-size:11px;color:#94a3b8;margin-bottom:4px">${axis}</div>${rows.join('<br/>')}`;
}

function sharedInteraction(enableDataZoom: boolean, enableToolbox: boolean): Partial<EChartsOption> {
  const bottom = enableDataZoom ? 52 : 28;
  return {
    tooltip: {
      trigger: 'axis',
      backgroundColor: 'rgba(11,12,14,0.96)',
      borderColor: '#2a2d33',
      borderWidth: 1,
      padding: [10, 12],
      textStyle: { color: '#e2e8f0', fontSize: 12 },
      axisPointer: {
        type: 'cross',
        crossStyle: { color: '#64748b' },
        label: { backgroundColor: '#334155', color: '#e2e8f0', fontFamily: 'ui-monospace, monospace' },
      },
      formatter: axisTooltipFormatter,
    },
    legend: {
      selectedMode: true,
      textStyle: { color: '#94a3b8', fontSize: 11 },
      top: 0,
      itemWidth: 14,
      itemHeight: 8,
    },
    grid: { left: 48, right: 16, top: 36, bottom },
    ...(enableDataZoom
      ? {
          dataZoom: [
            {
              type: 'inside',
              xAxisIndex: 0,
              filterMode: 'none',
            },
            {
              type: 'slider',
              xAxisIndex: 0,
              height: 18,
              bottom: 4,
              borderColor: '#2a2d33',
              backgroundColor: 'rgba(11,12,14,0.8)',
              fillerColor: 'rgba(56,189,248,0.12)',
              handleStyle: { color: '#38bdf8', borderColor: '#0ea5e9' },
              dataBackground: {
                lineStyle: { color: '#475569' },
                areaStyle: { color: 'rgba(71,85,105,0.25)' },
              },
              textStyle: { color: '#64748b', fontSize: 10 },
            },
          ],
        }
      : {}),
    ...(enableToolbox
      ? {
          toolbox: {
            right: 8,
            top: 0,
            iconStyle: { borderColor: '#64748b' },
            emphasis: { iconStyle: { borderColor: '#94a3b8' } },
            feature: {
              restore: { title: 'Reset zoom' },
              saveAsImage: {
                title: 'Save',
                backgroundColor: '#0b0c0e',
                pixelRatio: 2,
              },
            },
          },
        }
      : {}),
  };
}

function buildOption(
  points: MetricPoint[],
  series: 'utilization' | 'io',
  enableDataZoom: boolean,
  enableToolbox: boolean,
  annotations: ChartAnnotation[],
): EChartsOption {
  ensureObservatoryTheme();
  const labels = points.map((p) => formatTs(p.ts));
  const markLine = buildMarkLine(points, labels, annotations);
  const base: EChartsOption = {
    backgroundColor: 'transparent',
    animation: true,
    animationDuration: 500,
    animationDurationUpdate: 350,
    animationEasingUpdate: 'cubicOut',
    ...sharedInteraction(enableDataZoom, enableToolbox),
  };

  if (series === 'utilization') {
    return {
      ...base,
      legend: { ...((base.legend as object) ?? {}), data: ['CPU', 'RAM', 'Disk'] },
      xAxis: {
        type: 'category',
        data: labels,
        axisLine: { lineStyle: { color: '#2a2d33' } },
        axisLabel: { color: '#64748b', fontSize: 10, hideOverlap: true },
      },
      yAxis: {
        type: 'value',
        min: 0,
        max: 100,
        axisLabel: { color: '#64748b', formatter: '{value}%' },
        splitLine: { lineStyle: { color: 'rgba(148,163,184,0.06)' } },
      },
      series: [
        {
          name: 'CPU',
          type: 'line',
          smooth: true,
          showSymbol: false,
          data: points.map((p) => p.cpu),
          lineStyle: { width: 2, color: '#22c55e' },
          areaStyle: { color: 'rgba(34,197,94,0.08)' },
          ...(markLine ? { markLine } : {}),
        },
        {
          name: 'RAM',
          type: 'line',
          smooth: true,
          showSymbol: false,
          data: points.map((p) => p.ram_pct),
          lineStyle: { width: 2, color: '#38bdf8' },
          areaStyle: { color: 'rgba(56,189,248,0.06)' },
        },
        {
          name: 'Disk',
          type: 'line',
          smooth: true,
          showSymbol: false,
          data: points.map((p) => p.disk_pct),
          lineStyle: { width: 2, color: '#f59e0b' },
        },
      ],
    };
  }

  return {
    ...base,
    legend: {
      ...((base.legend as object) ?? {}),
      data: ['Net RX', 'Net TX', 'Disk read', 'Disk write'],
    },
    xAxis: {
      type: 'category',
      data: labels,
      axisLine: { lineStyle: { color: '#2a2d33' } },
      axisLabel: { color: '#64748b', fontSize: 10, hideOverlap: true },
    },
    yAxis: {
      type: 'value',
      axisLabel: { color: '#64748b', formatter: '{value} KB/s' },
      splitLine: { lineStyle: { color: 'rgba(148,163,184,0.06)' } },
    },
    series: [
      {
        name: 'Net RX',
        type: 'line',
        smooth: true,
        showSymbol: false,
        data: points.map((p) => p.net_rx_kbps ?? 0),
        lineStyle: { color: '#d946ef' },
        ...(markLine ? { markLine } : {}),
      },
      {
        name: 'Net TX',
        type: 'line',
        smooth: true,
        showSymbol: false,
        data: points.map((p) => p.net_tx_kbps ?? 0),
        lineStyle: { color: '#a855f7' },
      },
      {
        name: 'Disk read',
        type: 'line',
        smooth: true,
        showSymbol: false,
        data: points.map((p) => p.disk_read_kbps ?? 0),
        lineStyle: { color: '#22d3ee' },
      },
      {
        name: 'Disk write',
        type: 'line',
        smooth: true,
        showSymbol: false,
        data: points.map((p) => p.disk_write_kbps ?? 0),
        lineStyle: { color: '#06b6d4' },
      },
    ],
  };
}

function ChartBody({
  option,
  height,
  chartGroup,
}: {
  option: EChartsOption;
  height: number;
  chartGroup?: string;
}) {
  const onChartReady = (instance: ECharts) => {
    if (chartGroup) registerChartGroup(instance, chartGroup);
  };

  return (
    <LazyECharts
      option={option}
      theme="observatory-dark"
      style={{ height, width: '100%' }}
      opts={{ renderer: 'canvas' }}
      notMerge={false}
      lazyUpdate
      onChartReady={onChartReady}
    />
  );
}

export function MetricChart({
  title,
  subtitle,
  points,
  series,
  annotations = [],
  height = 280,
  loading = false,
  enableDataZoom = false,
  enableToolbox = false,
  enableFullscreen = false,
  chartGroup,
  accent = series === 'io' ? 'io' : 'cpu',
}: Props) {
  const [fullscreen, setFullscreen] = useState(false);
  const option = useMemo(
    () => buildOption(points, series, enableDataZoom, enableToolbox, annotations),
    [points, series, enableDataZoom, enableToolbox, annotations],
  );

  const annotationHint =
    annotations.length > 0
      ? ` · ${annotations.length} marker${annotations.length === 1 ? '' : 's'}`
      : '';

  const fullscreenAction =
    enableFullscreen && points.length && !loading ? (
      <button
        type="button"
        className="rounded px-1.5 py-0.5 text-[11px] font-medium text-slate-500 transition-colors hover:bg-[#1a1c20] hover:text-sky-300"
        onClick={() => setFullscreen(true)}
        aria-label="Fullscreen chart"
      >
        ⛶
      </button>
    ) : null;

  const chartHeight = fullscreen ? Math.min(720, typeof window !== 'undefined' ? window.innerHeight - 120 : 600) : height;
  const resolvedSubtitle = `${subtitle ?? ''}${annotationHint}`;

  return (
    <>
      <DashboardPanel
        title={title}
        subtitle={resolvedSubtitle}
        accent={accent}
        actions={fullscreenAction}
        noPadding
        className="fade-in chart-panel-bg"
      >
        <div className="px-1 pb-2 pt-1 sm:px-2">
          {loading ? (
            <ChartSkeleton height={height} />
          ) : !points.length ? (
            <div className="flex items-center justify-center text-sm text-slate-500" style={{ height }}>
              Waiting for metrics…
            </div>
          ) : (
            <div className="w-full" style={{ height }}>
              <ChartBody option={option} height={height} chartGroup={chartGroup} />
            </div>
          )}
        </div>
      </DashboardPanel>

      <ChartFullscreenModal open={fullscreen} title={title} onClose={() => setFullscreen(false)}>
        <DashboardPanel title={title} subtitle={resolvedSubtitle} accent={accent} noPadding className="chart-panel-bg min-h-[480px]">
          <div className="p-2" style={{ height: chartHeight }}>
            <ChartBody option={option} height={chartHeight} chartGroup={chartGroup} />
          </div>
        </DashboardPanel>
      </ChartFullscreenModal>
    </>
  );
}
