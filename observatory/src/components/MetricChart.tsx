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
import { useIsPhone } from '../hooks/useMediaQuery';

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

function nearestCategoryIndex(points: MetricPoint[], ts: string): number | null {
  if (!points.length) return null;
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
  return best;
}

function annotationLineColor(a: ChartAnnotation): string {
  if (a.kind === 'deploy') {
    return a.status === 'failed' ? '#f87171' : '#38bdf8';
  }
  return a.status === 'critical' ? '#f87171' : '#fbbf24';
}

function buildMarkLine(points: MetricPoint[], annotations: ChartAnnotation[]) {
  if (!annotations.length || !points.length) return undefined;

  const data: {
    name: string;
    xAxis: number;
    label: { formatter: string; color: string; show: boolean };
    lineStyle: { color: string; type: 'solid' | 'dashed'; width: number; opacity: number };
  }[] = [];

  for (const a of annotations) {
    const idx = nearestCategoryIndex(points, a.ts);
    if (idx == null) continue;
    data.push({
      name: a.detail ? `${a.label}: ${a.detail}` : a.label,
      xAxis: idx,
      label: {
        show: true,
        formatter: a.label,
        color: annotationLineColor(a),
      },
      lineStyle: {
        color: annotationLineColor(a),
        type: a.kind === 'deploy' ? 'solid' : 'dashed',
        width: 2,
        opacity: 0.95,
      },
    });
  }

  if (!data.length) return undefined;

  return {
    silent: false,
    symbol: 'none',
    animation: false,
    precision: 0,
    label: {
      show: true,
      position: 'insideStartTop' as const,
      fontSize: 10,
      distance: 6,
      backgroundColor: 'rgba(11,12,14,0.85)',
      padding: [2, 4] as [number, number],
      borderRadius: 2,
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

function sharedInteraction(
  enableDataZoom: boolean,
  enableToolbox: boolean,
  compact = false,
): Partial<EChartsOption> {
  const bottom = enableDataZoom ? 52 : 28;
  return {
    tooltip: {
      trigger: 'axis',
      confine: true,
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
    grid: compact ? { left: 36, right: 8, top: 44, bottom } : { left: 48, right: 16, top: 36, bottom },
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
  compact = false,
): EChartsOption {
  ensureObservatoryTheme();
  const labels = points.map((p) => formatTs(p.ts));
  const markLine = buildMarkLine(points, annotations);
  const base: EChartsOption = {
    backgroundColor: 'transparent',
    animation: true,
    animationDuration: 500,
    animationDurationUpdate: 350,
    animationEasingUpdate: 'cubicOut',
    ...sharedInteraction(enableDataZoom, enableToolbox, compact),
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
        axisLabel: { color: '#64748b', fontSize: compact ? 10 : 12, formatter: '{value}%' },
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
      axisLabel: { color: '#64748b', fontSize: compact ? 10 : 12, formatter: compact ? '{value}' : '{value} KB/s' },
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
  remountKey,
}: {
  option: EChartsOption;
  height: number;
  chartGroup?: string;
  remountKey: string;
}) {
  const onChartReady = (instance: ECharts) => {
    if (chartGroup) registerChartGroup(instance, chartGroup);
  };

  return (
    <LazyECharts
      key={remountKey}
      option={option}
      theme="observatory-dark"
      style={{ height, width: '100%' }}
      opts={{ renderer: 'canvas' }}
      notMerge
      lazyUpdate={false}
      onChartReady={onChartReady}
    />
  );
}

function AnnotationStrip({ annotations }: { annotations: ChartAnnotation[] }) {
  if (!annotations.length) return null;
  return (
    <ul className="m-0 flex list-none flex-wrap gap-1.5 px-2 pb-2 pt-0">
      {annotations.slice(0, 12).map((a) => (
        <li
          key={a.id}
          className="inline-flex max-w-full items-center gap-1.5 rounded border border-[#2a2d33] bg-[#0b0c0e]/80 px-2 py-0.5 text-[10px] text-slate-400"
          title={a.detail ?? a.label}
        >
          <span
            className="h-1.5 w-1.5 shrink-0 rounded-full"
            style={{ background: annotationLineColor(a) }}
            aria-hidden
          />
          <span className="truncate font-medium" style={{ color: annotationLineColor(a) }}>
            {a.label}
          </span>
          {a.detail ? <span className="truncate text-slate-500">{a.detail}</span> : null}
          <time className="shrink-0 font-mono text-slate-600">{formatTs(a.ts)}</time>
        </li>
      ))}
      {annotations.length > 12 ? (
        <li className="px-1 text-[10px] text-slate-600">+{annotations.length - 12} more</li>
      ) : null}
    </ul>
  );
}

export function MetricChart({
  title,
  subtitle,
  points,
  series,
  annotations = [],
  height: requestedHeight = 280,
  loading = false,
  enableDataZoom = false,
  enableToolbox = false,
  enableFullscreen = false,
  chartGroup,
  accent = series === 'io' ? 'io' : 'cpu',
}: Props) {
  const [fullscreen, setFullscreen] = useState(false);
  const isPhone = useIsPhone();
  // Phones get a shorter chart, no toolbox (it overlaps the legend) and a tighter grid.
  const height = isPhone ? Math.min(requestedHeight, 220) : requestedHeight;
  const option = useMemo(
    () => buildOption(points, series, enableDataZoom, enableToolbox && !isPhone, annotations, isPhone),
    [points, series, enableDataZoom, enableToolbox, annotations, isPhone],
  );

  const remountKey = `${series}-${points.length}-${annotations.map((a) => a.id).join(',')}`;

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

  const chartHeight = fullscreen
    ? Math.max(240, Math.min(720, typeof window !== 'undefined' ? window.innerHeight - 140 : 600))
    : height;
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
        <div className="px-1 pb-1 pt-1 sm:px-2">
          {loading ? (
            <ChartSkeleton height={height} />
          ) : !points.length ? (
            <div className="flex items-center justify-center text-sm text-slate-500" style={{ height }}>
              Waiting for metrics…
            </div>
          ) : (
            <>
              <div className="w-full" style={{ height }}>
                <ChartBody option={option} height={height} chartGroup={chartGroup} remountKey={remountKey} />
              </div>
              <AnnotationStrip annotations={annotations} />
            </>
          )}
        </div>
      </DashboardPanel>

      <ChartFullscreenModal open={fullscreen} title={title} onClose={() => setFullscreen(false)}>
        <DashboardPanel title={title} subtitle={resolvedSubtitle} accent={accent} noPadding className="chart-panel-bg">
          <div className="p-2" style={{ height: chartHeight }}>
            <ChartBody option={option} height={chartHeight} chartGroup={chartGroup} remountKey={`fs-${remountKey}`} />
          </div>
          <AnnotationStrip annotations={annotations} />
        </DashboardPanel>
      </ChartFullscreenModal>
    </>
  );
}
