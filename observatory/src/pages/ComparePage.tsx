import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { fetchOverview, fetchServerMetrics } from '../api/client';
import type { MetricRange } from '../api/types';
import { DashboardPanel } from '../components/DashboardPanel';
import { MetricChart } from '../components/MetricChart';
import { TimeRangeBar } from '../components/TimeRangeBar';
import { usePageToolbar } from '../context/ToolbarContext';

const COMPARE_ZOOM_GROUP = 'observatory-compare-util';

export function ComparePage() {
  const [range, setRange] = useState<MetricRange>('24h');
  const overview = useQuery({ queryKey: ['overview'], queryFn: fetchOverview });
  const servers = overview.data?.servers ?? [];

  const [leftId, setLeftId] = useState<number | ''>('');
  const [rightId, setRightId] = useState<number | ''>('');

  const effectiveLeft = leftId === '' && servers[0] ? servers[0].id : leftId;
  const effectiveRight = rightId === '' && servers[1] ? servers[1].id : rightId;

  const left = useQuery({
    queryKey: ['metrics', effectiveLeft, range],
    queryFn: () => fetchServerMetrics(Number(effectiveLeft), range),
    enabled: typeof effectiveLeft === 'number' && effectiveLeft > 0,
  });

  const right = useQuery({
    queryKey: ['metrics', effectiveRight, range],
    queryFn: () => fetchServerMetrics(Number(effectiveRight), range),
    enabled: typeof effectiveRight === 'number' && effectiveRight > 0,
  });

  const leftName = useMemo(
    () => servers.find((s) => s.id === effectiveLeft)?.name ?? 'Server A',
    [servers, effectiveLeft],
  );
  const rightName = useMemo(
    () => servers.find((s) => s.id === effectiveRight)?.name ?? 'Server B',
    [servers, effectiveRight],
  );

  const toolbar = useMemo(() => <TimeRangeBar value={range} onChange={setRange} compact />, [range]);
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
              value={effectiveLeft === '' ? '' : String(effectiveLeft)}
              onChange={(e) => setLeftId(Number(e.target.value))}
            >
              {servers.map((s) => (
                <option key={s.id} value={s.id}>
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
              value={effectiveRight === '' ? '' : String(effectiveRight)}
              onChange={(e) => setRightId(Number(e.target.value))}
            >
              {servers.map((s) => (
                <option key={s.id} value={s.id}>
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
