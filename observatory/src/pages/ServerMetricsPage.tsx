import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import {
  collectServerMetrics,
  fetchOverview,
  fetchServerAnnotations,
  fetchServerMetrics,
} from '../api/client';
import type { MetricRange } from '../api/types';
import { AlertsPanel } from '../components/AlertsPanel';
import { FilesystemPanel } from '../components/FilesystemPanel';
import { LastUpdated } from '../components/LastUpdated';
import { LogAlertRulesPanel } from '../components/LogAlertRulesPanel';
import { MetricChart } from '../components/MetricChart';
import { MiniSparkline } from '../components/MiniSparkline';
import { MonitoringSetupWizard } from '../components/MonitoringSetupWizard';
import { RefreshControl } from '../components/RefreshControl';
import { ServerAlertRulesPanel } from '../components/ServerAlertRulesPanel';
import { ServerRuntimePanels } from '../components/ServerRuntimePanels';
import { ServerSectionNav } from '../components/ServerSectionNav';
import { ServerSystemdWatchesPanel } from '../components/ServerSystemdWatchesPanel';
import { StatPanel } from '../components/StatPanel';
import { StatRowSkeleton } from '../components/Skeleton';
import { TimeRangeBar } from '../components/TimeRangeBar';
import { VariablesBar } from '../components/VariablesBar';
import { useAuth } from '../context/AuthContext';
import { usePageToolbar } from '../context/ToolbarContext';
import { useIsPhone } from '../hooks/useMediaQuery';
import { useRefreshInterval, type RefreshChoice } from '../hooks/useRefreshInterval';
import { downloadMetricsCsv } from '../lib/export';
import { rememberLastServer } from '../lib/lastServer';
import { asMetricNumber, formatPct, usageColor } from '../lib/colors';

const MONITOR_HASHES = new Set([
  'stats',
  'charts',
  'runtime',
  'rules',
  'watches',
  'setup',
  'log-alerts',
]);

function scrollToMonitorHash(): void {
  const hash = window.location.hash.replace(/^#/, '');
  if (!MONITOR_HASHES.has(hash)) return;
  requestAnimationFrame(() => {
    document.getElementById(hash)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
}

const RANGES: MetricRange[] = ['1h', '6h', '24h', '7d', '30d'];

const RANGE_HINT: Record<MetricRange, string> = {
  '1h': 'Live window · refreshes while open',
  '6h': 'Recent activity · refreshes while open',
  '24h': 'Last day · hourly rollups when dense',
  '7d': 'Last week · rolled up samples',
  '30d': 'Last month · daily rollups',
};

function parseLoad(load: string | null | undefined): number | null {
  if (!load) return null;
  const first = load.split(/\s+/)[0];
  const n = Number(first);
  return Number.isFinite(n) ? n : null;
}

function parseRange(raw: string | null): MetricRange | null {
  if (!raw) return null;
  return RANGES.includes(raw as MetricRange) ? (raw as MetricRange) : null;
}

export function ServerMetricsPage() {
  const { serverId: serverParam } = useParams();
  const serverRef = (serverParam ?? '').trim();
  const isPhone = useIsPhone();
  const [searchParams, setSearchParams] = useSearchParams();
  const initialRange = parseRange(searchParams.get('range')) ?? '1h';
  const [range, setRange] = useState<MetricRange>(initialRange);
  const { refreshMs, refreshSec, setRefreshSec } = useRefreshInterval();
  const { features, session } = useAuth();
  const queryClient = useQueryClient();
  const [collectMsg, setCollectMsg] = useState<string | null>(null);

  const canCollect =
    Boolean(features?.metrics) &&
    ((session?.abilities ?? []).includes('*') ||
      (session?.abilities ?? []).includes('admin') ||
      (session?.abilities ?? []).includes('read') ||
      (session?.abilities ?? []).includes('deploy'));

  useEffect(() => {
    if (serverRef) rememberLastServer(serverRef);
  }, [serverRef]);

  useEffect(() => {
    scrollToMonitorHash();
    const onHash = () => scrollToMonitorHash();
    window.addEventListener('hashchange', onHash);
    return () => window.removeEventListener('hashchange', onHash);
  }, [serverRef]);

  useEffect(() => {
    const fromUrl = parseRange(searchParams.get('range'));
    if (fromUrl && fromUrl !== range) setRange(fromUrl);
    const refreshRaw = searchParams.get('refresh');
    if (refreshRaw != null && refreshRaw !== '') {
      const n = Number(refreshRaw);
      if ([0, 15, 30, 60].includes(n) && n !== refreshSec) setRefreshSec(n as RefreshChoice);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams]);

  const collectMut = useMutation({
    mutationFn: () => collectServerMetrics(serverRef),
    onSuccess: async (res) => {
      setCollectMsg(
        res.ok
          ? `Collected · CPU ${res.cpu ?? '—'}% · RAM ${res.ram_pct ?? '—'}% · Disk ${res.disk_pct ?? '—'}%`
          : res.message || 'Collect failed',
      );
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['metrics', serverRef] }),
        queryClient.invalidateQueries({ queryKey: ['overview'] }),
        queryClient.invalidateQueries({ queryKey: ['filesystems', serverRef] }),
      ]);
    },
    onError: (e) => setCollectMsg((e as Error).message || 'Collect failed'),
  });

  const syncParams = useCallback(
    (nextRange: MetricRange, nextRefresh: RefreshChoice) => {
      const nextParams = new URLSearchParams(searchParams);
      nextParams.set('range', nextRange);
      nextParams.set('refresh', String(nextRefresh));
      setSearchParams(nextParams, { replace: true });
    },
    [searchParams, setSearchParams],
  );

  const onRangeChange = useCallback(
    (next: MetricRange) => {
      setRange(next);
      syncParams(next, refreshSec);
    },
    [refreshSec, syncParams],
  );

  const onRefreshChange = useCallback(
    (sec: RefreshChoice) => {
      setRefreshSec(sec);
      syncParams(range, sec);
    },
    [range, setRefreshSec, syncParams],
  );

  const overview = useQuery({
    queryKey: ['overview'],
    queryFn: fetchOverview,
  });

  const server = overview.data?.servers.find(
    (s) => s.public_id === serverRef || String(s.id) === serverRef,
  );

  const liveRange = range === '1h' || range === '6h';
  const canFetch = Boolean(serverRef);

  const metrics = useQuery({
    queryKey: ['metrics', serverRef, range],
    queryFn: () => fetchServerMetrics(serverRef, range),
    enabled: canFetch,
    refetchInterval: liveRange ? refreshMs : false,
    placeholderData: (prev) => prev,
  });

  const annotations = useQuery({
    queryKey: ['annotations', serverRef, range],
    queryFn: () => fetchServerAnnotations(serverRef, range),
    enabled: canFetch,
    staleTime: 30_000,
    refetchInterval: liveRange ? (typeof refreshMs === 'number' ? Math.max(refreshMs, 60_000) : 60_000) : false,
  });

  const latest = useMemo(() => {
    const points = metrics.data?.points ?? [];
    return points.length ? points[points.length - 1] : null;
  }, [metrics.data]);

  const chartAnnotations = annotations.data?.annotations ?? [];
  const pointCount = metrics.data?.points.length ?? 0;
  const rangeFetching = metrics.isFetching && !metrics.isLoading;
  const csvRef = server?.public_id || serverRef;

  const toolbar = useMemo(
    () => (
      <VariablesBar
        serverRef={serverRef}
        showServerPicker
        range={range}
        onRangeChange={onRangeChange}
        refreshSec={refreshSec}
        onRefreshChange={onRefreshChange}
        showRefresh={liveRange}
        extra={
          pointCount ? (
            <button
              type="button"
              className="rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-500 transition-colors hover:bg-[#15171a] hover:text-sky-300"
              onClick={() => downloadMetricsCsv(metrics.data!.points, { serverRef: csvRef, range })}
            >
              CSV
            </button>
          ) : null
        }
      />
    ),
    [serverRef, csvRef, range, refreshSec, liveRange, pointCount, metrics.data, onRangeChange, onRefreshChange],
  );
  usePageToolbar(toolbar);

  if (!serverRef) {
    return (
      <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
        Invalid server.
      </div>
    );
  }

  const loadVal = latest ? parseLoad(latest.load) : null;
  const resolution = metrics.data?.resolution ?? '…';
  const windowLabel =
    metrics.data?.from && metrics.data?.to
      ? `${new Date(metrics.data.from).toLocaleString()} → ${new Date(metrics.data.to).toLocaleString()}`
      : null;

  const latestCpu = asMetricNumber(latest?.cpu);
  const latestRam = asMetricNumber(latest?.ram_pct);
  const latestDisk = asMetricNumber(latest?.disk_pct);
  const peak = Math.max(latestCpu ?? 0, latestRam ?? 0, latestDisk ?? 0);
  const healthTone = latest
    ? peak >= 85
      ? 'Critical'
      : peak >= 60
        ? 'Elevated'
        : 'Healthy'
    : 'Quiet';

  return (
    <div className="page fade-in">
      <header className="server-hero px-4 py-4 sm:px-5 sm:py-5">
        <p className="m-0 mb-1 text-xs text-slate-600">
          <Link to="/servers" className="text-slate-500 no-underline hover:text-sky-300 hover:no-underline">
            Servers
          </Link>
          <span className="mx-1.5 text-slate-700">/</span>
          <span className="text-slate-400">{server?.name ?? 'Server'}</span>
        </p>
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0">
            <h1 className="font-display m-0 break-words text-xl font-semibold tracking-tight text-slate-50 sm:text-2xl">
              {server?.name ?? 'Server'}
            </h1>
            {server ? (
              <p className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500">
                <span className="font-mono text-xs text-slate-500">
                  {server.host}:{server.port}
                </span>
                {liveRange ? (
                  <LastUpdated dataUpdatedAt={metrics.dataUpdatedAt} isFetching={rangeFetching} />
                ) : null}
              </p>
            ) : null}
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <span
              className={`status-pill ${
                healthTone === 'Healthy'
                  ? 'status-pill-ok'
                  : healthTone === 'Elevated'
                    ? 'status-pill-warn'
                    : healthTone === 'Critical'
                      ? 'status-pill-crit'
                      : 'status-pill-muted'
              }`}
            >
              {healthTone}
            </span>
            {latest ? (
              <div className="flex gap-2 font-mono text-[11px] tabular-nums text-slate-400">
                <span style={{ color: usageColor(latestCpu) }}>CPU {formatPct(latestCpu)}%</span>
                <span className="text-slate-700">·</span>
                <span style={{ color: usageColor(latestRam) }}>RAM {formatPct(latestRam)}%</span>
                <span className="text-slate-700">·</span>
                <span style={{ color: usageColor(latestDisk) }}>Disk {formatPct(latestDisk)}%</span>
              </div>
            ) : null}
          </div>
        </div>
      </header>

      <div className="z-20 space-y-3 rounded-xl border border-[#2a2d33] bg-[#111214]/95 px-3 py-3 shadow-lg shadow-black/20 backdrop-blur-md sm:px-4 md:sticky md:top-0">
        <ServerSectionNav />
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[#2a2d33]/80 pt-3">
          <div className="min-w-0 space-y-1.5">
            <p className="m-0 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Timeline</p>
            <TimeRangeBar value={range} onChange={onRangeChange} compact={isPhone} />
          </div>
          <div className="flex flex-wrap items-center gap-3">
            {liveRange ? (
              <div className="space-y-1.5">
                <p className="m-0 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Refresh</p>
                <RefreshControl value={refreshSec} onChange={onRefreshChange} />
              </div>
            ) : null}
            {canCollect ? (
              <button
                type="button"
                className="btn-secondary-sm self-end hover:border-emerald-500/40 hover:text-emerald-300"
                disabled={collectMut.isPending}
                onClick={() => {
                  setCollectMsg(null);
                  collectMut.mutate();
                }}
              >
                {collectMut.isPending ? 'Collecting…' : 'Collect metrics'}
              </button>
            ) : null}
            {pointCount ? (
              <button
                type="button"
                className="btn-secondary-sm self-end"
                onClick={() => downloadMetricsCsv(metrics.data!.points, { serverRef: csvRef, range })}
              >
                Export CSV
              </button>
            ) : null}
          </div>
        </div>
        {collectMsg ? <p className="m-0 text-xs text-emerald-300/90">{collectMsg}</p> : null}
        <p className="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
          <span>{RANGE_HINT[range]}</span>
          {windowLabel ? (
            <>
              <span className="text-slate-700">·</span>
              <span className="hidden font-mono text-[11px] text-slate-400 sm:inline">{windowLabel}</span>
            </>
          ) : null}
          {rangeFetching ? <span className="text-sky-400/80">Updating…</span> : null}
          {metrics.data ? (
            <>
              <span className="text-slate-700">·</span>
              <span>
                {pointCount} point{pointCount === 1 ? '' : 's'} · {resolution}
              </span>
            </>
          ) : null}
        </p>
      </div>

      {metrics.error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
          {(metrics.error as Error).message}
        </div>
      ) : null}

      <div id="stats" className="scroll-mt-28">
        {metrics.isLoading ? (
          <StatRowSkeleton />
        ) : latest ? (
          <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <StatPanel
              title="CPU"
              value={latest.cpu}
              unit="%"
              accent="cpu"
              thresholdPct={latest.cpu}
              deltaLabel={`End of ${range}`}
              sparkline={<MiniSparkline points={(metrics.data?.points ?? []).slice(-48)} metric="cpu" height={48} />}
            />
            <StatPanel
              title="Memory"
              value={latest.ram_pct}
              unit="%"
              accent="ram"
              thresholdPct={latest.ram_pct}
              deltaLabel={`End of ${range}`}
              sparkline={<MiniSparkline points={(metrics.data?.points ?? []).slice(-48)} metric="ram" height={48} />}
            />
            <StatPanel
              title="Disk"
              value={latest.disk_pct}
              unit="%"
              accent="disk"
              thresholdPct={latest.disk_pct}
              deltaLabel={`End of ${range}`}
              sparkline={<MiniSparkline points={(metrics.data?.points ?? []).slice(-48)} metric="disk" height={48} />}
            />
            <StatPanel
              title="Load"
              value={loadVal ?? latest.load ?? '—'}
              unit={loadVal != null ? '' : undefined}
              accent="neutral"
              subtitle="1m · 5m · 15m"
              deltaLabel={latest.load ? `avg ${latest.load}` : 'No load data'}
            />
          </div>
        ) : !metrics.isLoading && !metrics.error ? (
          <div className="rounded-xl border border-dashed border-[#2a2d33] bg-[#111214]/50 px-5 py-8 text-center">
            <p className="m-0 text-sm font-medium text-slate-300">No metrics in this timeline</p>
            <p className="mt-1 text-xs text-slate-500">
              Try{' '}
              <button type="button" className="text-sky-400 hover:underline" onClick={() => onRangeChange('24h')}>
                24h
              </button>
              {' or '}
              <button type="button" className="text-sky-400 hover:underline" onClick={() => onRangeChange('7d')}>
                7d
              </button>
              , or use <span className="text-slate-400">Collect metrics</span> above.
            </p>
          </div>
        ) : null}
      </div>

      <section className="monitor-band space-y-4 p-4 sm:p-5 scroll-mt-28">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="m-0 text-[11px] font-semibold uppercase tracking-[0.14em] text-sky-400/90">
              Monitoring home
            </p>
            <h2 className="font-display m-0 mt-1 text-lg font-semibold tracking-tight text-slate-50">
              Watch this server
            </h2>
            <p className="m-0 mt-1 max-w-xl text-xs text-slate-500">
              Scan what’s running, add threshold rules and systemd watches, then alert on log patterns — all here.
            </p>
          </div>
          <button
            type="button"
            className="btn-primary-sm"
            onClick={() => document.getElementById('setup')?.scrollIntoView({ behavior: 'smooth' })}
          >
            Open setup
          </button>
        </div>
        <MonitoringSetupWizard serverRef={serverRef} forceShow />
        <div className="grid gap-4 lg:grid-cols-2">
          <ServerAlertRulesPanel serverRef={serverRef} />
          <ServerSystemdWatchesPanel serverRef={serverRef} />
        </div>
        <LogAlertRulesPanel serverRef={serverRef} />
      </section>

      <AlertsPanel
        serverPublicId={server?.public_id ?? null}
        serverId={server?.id ?? null}
        compact
      />

      <FilesystemPanel serverRef={serverRef} refreshMs={liveRange ? refreshMs : false} />

      {annotations.isFetched && chartAnnotations.length === 0 && pointCount > 0 ? (
        <p className="m-0 text-xs text-slate-600">
          No deploy or alert markers in this {range} window — try a longer range, or trigger a deploy / threshold alert.
        </p>
      ) : null}

      <div id="charts" className="space-y-4 scroll-mt-28">
        <MetricChart
          title="Utilization"
          subtitle={`${resolution} · ${range}${windowLabel ? ` · ${windowLabel}` : ''}`}
          points={metrics.data?.points ?? []}
          series="utilization"
          annotations={chartAnnotations}
          loading={metrics.isLoading}
          enableDataZoom
          enableToolbox
          enableFullscreen
          accent="cpu"
        />
        <MetricChart
          title="Network & disk I/O"
          subtitle={`KB/s · ${range}`}
          points={metrics.data?.points ?? []}
          series="io"
          annotations={chartAnnotations}
          loading={metrics.isLoading}
          enableDataZoom
          enableToolbox
          enableFullscreen
          accent="io"
        />
      </div>

      <div id="runtime" className="scroll-mt-28">
        <ServerRuntimePanels serverRef={serverRef} refreshMs={liveRange ? refreshMs : false} />
      </div>
    </div>
  );
}
