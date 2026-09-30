import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { acknowledgeAlert, acknowledgeAllAlerts, fetchRecentAlerts } from '../api/client';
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

interface Props {
  serverId?: number | null;
  serverPublicId?: string | null;
  limit?: number;
  compact?: boolean;
}

function matchesServer(
  alert: MonitoringAlert,
  serverId: number | null,
  serverPublicId: string | null,
): boolean {
  if (serverId == null && !serverPublicId) return true;
  const link = alert.link ?? '';
  const needles = [
    serverPublicId ? `/servers/${serverPublicId}` : null,
    serverId != null ? `/servers/${serverId}` : null,
  ].filter(Boolean) as string[];
  return needles.some(
    (n) =>
      link.endsWith(n) || link.includes(`${n}/`) || link.includes(`${n}?`) || link.includes(`${n}#`),
  );
}

export function AlertsPanel({
  serverId = null,
  serverPublicId = null,
  limit = 12,
  compact = false,
}: Props) {
  const qc = useQueryClient();
  const { data, isLoading, error } = useQuery({
    queryKey: ['alerts', 'recent', limit],
    queryFn: () => fetchRecentAlerts(limit),
    staleTime: 30_000,
  });

  const ackOne = useMutation({
    mutationFn: acknowledgeAlert,
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['alerts'] });
    },
  });

  const ackAll = useMutation({
    mutationFn: acknowledgeAllAlerts,
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['alerts'] });
    },
  });

  const alerts = (data?.alerts ?? []).filter((a) => matchesServer(a, serverId ?? null, serverPublicId ?? null));
  const unread = alerts.filter((a) => !a.read_at).length;

  return (
    <DashboardPanel
      title="Recent alerts"
      subtitle={serverPublicId || serverId ? 'This server' : 'Monitoring & critical'}
      accent="disk"
      actions={
        unread > 0 ? (
          <button
            type="button"
            className="rounded px-1.5 py-0.5 text-[11px] font-medium text-slate-500 hover:bg-[#1a1c20] hover:text-sky-300"
            disabled={ackAll.isPending}
            onClick={() => ackAll.mutate()}
          >
            Ack all
          </button>
        ) : null
      }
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
              className={`rounded-md border border-[#2a2d33] border-l-2 bg-[#0b0c0e]/60 px-3 py-2 ${alertTone(a.type)} ${
                a.read_at ? 'opacity-60' : ''
              }`}
            >
              <div className="flex flex-wrap items-baseline justify-between gap-2">
                <span className="text-sm font-medium text-slate-200">{a.title}</span>
                <div className="flex items-center gap-2">
                  <time className="font-mono text-[10px] text-slate-600">{formatWhen(a.created_at)}</time>
                  {!a.read_at ? (
                    <button
                      type="button"
                      className="text-[10px] font-medium text-sky-400/90 hover:text-sky-300"
                      disabled={ackOne.isPending}
                      onClick={() => ackOne.mutate(a.id)}
                    >
                      Ack
                    </button>
                  ) : (
                    <span className="text-[10px] text-slate-600">acked</span>
                  )}
                </div>
              </div>
              {a.body && !compact ? <p className="m-0 mt-1 text-xs text-slate-500">{a.body}</p> : null}
            </li>
          ))}
        </ul>
      )}
    </DashboardPanel>
  );
}
