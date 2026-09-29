import { useQuery } from '@tanstack/react-query';
import { fetchRecentAlerts } from '../api/client';
import type { MonitoringAlert } from '../api/types';
import { DashboardPanel } from './DashboardPanel';

function alertTone(type: string): string {
  if (type === 'critical') return 'border-l-red-500/80';
  if (type === 'alert') return 'border-l-amber-500/80';
  return 'border-l-slate-600';
}

function formatWhen(iso: string): string {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString(undefined, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

function matchesServer(alert: MonitoringAlert, serverId: number | null): boolean {
  if (serverId == null) return true;
  const link = alert.link ?? '';
  return link.includes(`/servers/${serverId}`) || link.includes(`/servers/${serverId}/`);
}

interface Props {
  serverId?: number | null;
  limit?: number;
  compact?: boolean;
}

export function AlertsPanel({ serverId = null, limit = 12, compact = false }: Props) {
  const { data, isLoading, error } = useQuery({
    queryKey: ['alerts', 'recent', limit],
    queryFn: () => fetchRecentAlerts(limit),
    staleTime: 30_000,
  });

  const alerts = (data?.alerts ?? []).filter((a) => matchesServer(a, serverId ?? null));

  return (
    <DashboardPanel
      title="Recent alerts"
      subtitle={serverId ? `Server #${serverId}` : 'Monitoring & critical'}
      accent="disk"
      className={compact ? '' : ''}
    >
      {error ? (
        <p className="m-0 text-sm text-red-300">{(error as Error).message}</p>
      ) : isLoading ? (
        <div className="space-y-2">
          {Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-12 animate-pulse rounded bg-[#15171a]" />
          ))}
        </div>
      ) : alerts.length === 0 ? (
        <p className="m-0 text-sm text-slate-500">No recent monitoring alerts.</p>
      ) : (
        <ul className="m-0 list-none space-y-2 p-0">
          {alerts.map((a) => (
            <li
              key={a.id}
              className={`rounded-md border border-[#2a2d33] border-l-2 bg-[#0b0c0e]/60 px-3 py-2 ${alertTone(a.type)}`}
            >
              <div className="flex flex-wrap items-baseline justify-between gap-2">
                <span className="text-sm font-medium text-slate-200">{a.title}</span>
                <time className="font-mono text-[10px] text-slate-600">{formatWhen(a.created_at)}</time>
              </div>
              {a.body && !compact ? <p className="m-0 mt-1 text-xs text-slate-500">{a.body}</p> : null}
            </li>
          ))}
        </ul>
      )}
    </DashboardPanel>
  );
}
