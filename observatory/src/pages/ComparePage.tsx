import { useQuery } from '@tanstack/react-query';
import { useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { fetchOverview, fetchServerMetrics } from '../api/client';
import type { MetricRange } from '../api/types';
import { DashboardPanel } from '../components/DashboardPanel';
import { MetricChart } from '../components/MetricChart';
import { VariablesBar } from '../components/VariablesBar';
import { usePageToolbar } from '../context/ToolbarContext';

const COMPARE_ZOOM_GROUP = 'observatory-compare-util';
const RANGES: MetricRange[] = ['1h', '6h', '24h', '7d', '30d'];

function parseRange(raw: string | null): MetricRange | null {
  if (!raw) return null;
  return RANGES.includes(raw as MetricRange) ? (raw as MetricRange) : null;
}

function serverKey(s: { id: number; public_id: string }): string {
  return s.public_id || String(s.id);
}

export function ComparePage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const [range, setRange] = useState<MetricRange>(parseRange(searchParams.get('range')) ?? '24h');
  const overview = useQuery({ queryKey: ['overview'], queryFn: fetchOverview });
  const servers = overview.data?.servers ?? [];

  const [leftRef, setLeftRef] = useState(() => searchParams.get('left') ?? '');
  const [rightRef, setRightRef] = useState(() => searchParams.get('right') ?? '');

  const effectiveLeft = leftRef || (servers[0] ? serverKey(servers[0]) : '');
  const effectiveRight = rightRef || (servers[1] ? serverKey(servers[1]) : '');

  useEffect(() => {
    const next = new URLSearchParams(searchParams);
    next.set('range', range);
    if (effectiveLeft) next.set('left', effectiveLeft);
    if (effectiveRight) next.set('right', effectiveRight);
    setSearchParams(next, { replace: true });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [range, effectiveLeft, effectiveRight]);

  const left = useQuery({
    queryKey: ['metrics', effectiveLeft, range],
    queryFn: () => fetchServerMetrics(effectiveLeft, range),
    enabled: Boolean(effectiveLeft),
  });

  const right = useQuery({
    queryKey: ['metrics', effectiveRight, range],
    queryFn: () => fetchServerMetrics(effectiveRight, range),
    enabled: Boolean(effectiveRight),
  });

  const leftName = useMemo(
    () => servers.find((s) => serverKey(s) === effectiveLeft)?.name ?? 'Server A',
    [servers, effectiveLeft],
  );
  const rightName = useMemo(
    () => servers.find((s) => serverKey(s) === effectiveRight)?.name ?? 'Server B',
    [servers, effectiveRight],
  );

  const toolbar = useMemo(
    () => <VariablesBar range={range} onRangeChange={setRange} showShare />,
    [range],
  );
  usePageToolbar(toolbar);

  return (
    <div className="page fade-in">
      <div>
        <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Compare servers</h1>
        <p className="mt-1 text-sm text-slate-500">Side-by-side utilization — zoom or brush one chart to sync the time window.</p>
      </div>

      <DashboardPanel title="Servers" accent="compare">
        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="field-label" htmlFor="left">
              Server A
            </label>
            <select
              id="left"
              className="field"
              value={effectiveLeft}
              onChange={(e) => setLeftRef(e.target.value)}
            >
              {servers.map((s) => (
                <option key={s.id} value={serverKey(s)}>
                  {s.name}
                </option>
              ))}
            </select>
          </div>
          <div>
            <label className="field-label" htmlFor="right">
              Server B
            </label>
            <select
              id="right"
              className="field"
              value={effectiveRight}
              onChange={(e) => setRightRef(e.target.value)}
            >
              {servers.map((s) => (
                <option key={s.id} value={serverKey(s)}>
                  {s.name}
                </option>
              ))}
            </select>
          </div>
        </div>
      </DashboardPanel>

      {servers.length < 2 ? (
        <DashboardPanel title="Compare" accent="neutral">
          <p className="m-0 text-sm text-slate-400">Add at least two servers to compare.</p>
        </DashboardPanel>
      ) : (
        <div className="grid gap-4 lg:grid-cols-2">
          <MetricChart
            title={leftName}
            subtitle={`${range} · linked zoom`}
            points={left.data?.points ?? []}
            series="utilization"
            height={260}
            loading={left.isLoading}
            enableDataZoom
            chartGroup={COMPARE_ZOOM_GROUP}
            accent="compare"
          />
          <MetricChart
            title={rightName}
            subtitle={`${range} · linked zoom`}
            points={right.data?.points ?? []}
            series="utilization"
            height={260}
            loading={right.isLoading}
            enableDataZoom
            chartGroup={COMPARE_ZOOM_GROUP}
            accent="compare"
          />
        </div>
      )}
    </div>
  );
}
