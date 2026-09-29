import { useState, type ReactNode } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { fetchOverview } from '../api/client';
import type { MetricRange } from '../api/types';
import { RefreshControl } from './RefreshControl';
import { TimeRangeBar } from './TimeRangeBar';
import type { RefreshChoice } from '../hooks/useRefreshInterval';
import { copyShareableUrl } from '../lib/export';

interface Props {
  serverId?: number | null;
  showServerPicker?: boolean;
  range?: MetricRange;
  onRangeChange?: (range: MetricRange) => void;
  refreshSec?: RefreshChoice;
  onRefreshChange?: (sec: RefreshChoice) => void;
  showRefresh?: boolean;
  showShare?: boolean;
  extra?: ReactNode;
}

/** Sticky Grafana-style variables: server · range · refresh · share. */
export function VariablesBar({
  serverId = null,
  showServerPicker = false,
  range,
  onRangeChange,
  refreshSec,
  onRefreshChange,
  showRefresh = false,
  showShare = true,
  extra,
}: Props) {
  const navigate = useNavigate();
  const [copied, setCopied] = useState(false);
  const overview = useQuery({
    queryKey: ['overview'],
    queryFn: fetchOverview,
    enabled: showServerPicker,
    staleTime: 60_000,
  });

  const servers = overview.data?.servers ?? [];

  return (
    <div className="flex flex-wrap items-center gap-2">
      {showServerPicker ? (
        <label className="inline-flex items-center gap-1.5">
          <span className="hidden text-[11px] uppercase tracking-wide text-slate-600 sm:inline">Server</span>
          <select
            className="field !w-auto !min-w-[9rem] !py-1 !text-xs"
            value={serverId != null ? String(serverId) : ''}
            onChange={(e) => {
              const id = Number(e.target.value);
              if (Number.isFinite(id) && id > 0) {
                const qs = new URLSearchParams(window.location.search);
                navigate(`/servers/${id}${qs.toString() ? `?${qs}` : ''}`);
              }
            }}
            aria-label="Server"
          >
            {servers.map((s) => (
              <option key={s.id} value={s.id}>
                {s.name}
              </option>
            ))}
          </select>
        </label>
      ) : null}

      {range && onRangeChange ? <TimeRangeBar value={range} onChange={onRangeChange} compact /> : null}

      {showRefresh && refreshSec != null && onRefreshChange ? (
        <RefreshControl value={refreshSec} onChange={onRefreshChange} />
      ) : null}

      {showShare ? (
        <button
          type="button"
          className="rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-500 transition-colors hover:bg-[#15171a] hover:text-sky-300"
          onClick={() => {
            void copyShareableUrl().then((ok) => {
              if (!ok) return;
              setCopied(true);
              window.setTimeout(() => setCopied(false), 1500);
            });
          }}
        >
          {copied ? 'Copied' : 'Copy link'}
        </button>
      ) : null}

      {extra}
    </div>
  );
}
