import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useState, type ReactNode } from 'react';
import { fetchServerRuntime, runDockerAction } from '../api/client';
import type { ServerRuntimeResponse } from '../api/types';
import { useAuth } from '../context/AuthContext';
import { ConfirmActionModal } from './ConfirmActionModal';
import { DashboardPanel } from './DashboardPanel';
import { LogPeekModal, type LogPeekTarget } from './LogPeekModal';

function statusTone(state: string | null | undefined): string {
  const s = (state ?? '').toLowerCase();
  if (['running', 'active', 'online'].includes(s)) return 'text-emerald-400';
  if (['exited', 'dead', 'failed', 'stopped', 'errored', 'inactive'].includes(s)) return 'text-red-400';
  if (['restarting', 'paused', 'stopping'].includes(s)) return 'text-amber-400';
  return 'text-slate-400';
}

function Empty({ children }: { children: string }) {
  return <p className="m-0 px-1 py-3 text-center text-xs text-slate-600">{children}</p>;
}

function TableShell({ children }: { children: ReactNode }) {
  return <div className="observatory-scroll overflow-x-auto">{children}</div>;
}

type DockerAction = 'restart' | 'start' | 'stop' | 'rm';

function actionButtonLabel(action: DockerAction): string {
  return action === 'rm' ? 'Delete' : action.charAt(0).toUpperCase() + action.slice(1);
}

function RuntimeTables({
  data,
  canActDocker,
  actingKey,
  actionError,
  onPeekDocker,
  onPeekPm2,
  onPeekJournal,
  onDockerAction,
}: {
  data: ServerRuntimeResponse;
  canActDocker: boolean;
  actingKey: string | null;
  actionError: string | null;
  onPeekDocker: (name: string) => void;
  onPeekPm2: (name: string) => void;
  onPeekJournal: (unit: string) => void;
  onDockerAction: (action: DockerAction, name: string) => void;
}) {
  const statsByName = new Map(
    (data.docker.stats ?? []).map((s) => [(s.name ?? '').replace(/^\//, ''), s]),
  );
  const canPeek = data.live && data.docker_monitoring;

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <DashboardPanel
        title="Docker containers"
        subtitle={
          data.docker.installed
            ? `${data.docker.items.length} container${data.docker.items.length === 1 ? '' : 's'}`
            : data.live
              ? 'Not installed'
              : 'Live inspect off'
        }
        accent="io"
      >
        {actionError ? (
          <p className="mb-2 rounded border border-red-500/30 bg-red-500/10 px-2 py-1.5 text-[11px] text-red-300">
            {actionError}
          </p>
        ) : null}
        {!data.docker.installed || data.docker.items.length === 0 ? (
          <Empty>{data.docker.installed ? 'No containers' : 'Docker not available on this host'}</Empty>
        ) : (
          <TableShell>
            <table className="w-full min-w-[480px] border-collapse text-left text-xs">
              <thead>
                <tr className="border-b border-slate-800 text-[10px] uppercase tracking-wide text-slate-500">
                  <th className="px-2 py-2 font-medium">Name</th>
                  <th className="px-2 py-2 font-medium">State</th>
                  <th className="px-2 py-2 font-medium">CPU</th>
                  <th className="px-2 py-2 font-medium">Mem</th>
                  <th className="px-2 py-2 font-medium">Disk</th>
                  <th className="px-2 py-2 font-medium text-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                {data.docker.items.map((c, i) => {
                  const name = (c.name ?? '').replace(/^\//, '');
                  const st = statsByName.get(name);
                  const busy = actingKey?.startsWith(`${name}:`) ?? false;
                  return (
                    <tr key={c.id ?? `${name}-${i}`} className="border-b border-slate-800/60">
                      <td className="px-2 py-2">
                        <div className="font-medium text-slate-200">{name || '—'}</div>
                        <div className="font-mono text-[10px] text-slate-600">{c.image ?? ''}</div>
                      </td>
                      <td className={`px-2 py-2 font-medium ${statusTone(c.state)}`}>{c.state ?? c.status ?? '—'}</td>
                      <td className="px-2 py-2 font-mono text-slate-300">{st?.cpu ?? '—'}</td>
                      <td className="px-2 py-2 font-mono text-slate-300">{st?.mem ?? '—'}</td>
                      <td className="px-2 py-2 font-mono text-slate-400">
                        {c.size_rw ?? '—'}
                        {c.size_virtual ? (
                          <span className="mt-0.5 block text-[10px] text-slate-600">virt {c.size_virtual}</span>
                        ) : null}
                      </td>
                      <td className="px-2 py-2 text-right whitespace-nowrap">
                        {canPeek && name ? (
                          <button
                            type="button"
                            className="rounded px-1.5 py-0.5 text-[10px] font-medium text-sky-400/90 hover:bg-sky-500/10 hover:text-sky-300"
                            onClick={() => onPeekDocker(name)}
                          >
                            Logs
                          </button>
                        ) : null}
                        {canActDocker && name ? (
                          <>
                            {(['restart', 'start', 'stop', 'rm'] as const).map((action) => (
                              <button
                                key={action}
                                type="button"
                                disabled={busy}
                                className={
                                  action === 'rm'
                                    ? 'ml-1 rounded px-1.5 py-0.5 text-[10px] font-medium text-red-400/90 hover:bg-red-500/10 hover:text-red-300 disabled:opacity-40'
                                    : 'ml-1 rounded px-1.5 py-0.5 text-[10px] font-medium text-slate-400 hover:bg-slate-800 hover:text-slate-200 disabled:opacity-40'
                                }
                                onClick={() => onDockerAction(action, name)}
                              >
                                {actingKey === `${name}:${action}` ? '…' : actionButtonLabel(action)}
                              </button>
                            ))}
                          </>
                        ) : null}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </TableShell>
        )}
      </DashboardPanel>

      <DashboardPanel
        title="PM2 workers"
        subtitle={
          data.pm2.installed
            ? `${data.pm2.items.length} process${data.pm2.items.length === 1 ? '' : 'es'}`
            : data.live
              ? 'Not installed'
              : 'Live inspect off'
        }
        accent="cpu"
      >
        {!data.pm2.installed || data.pm2.items.length === 0 ? (
          <Empty>{data.pm2.installed ? 'No PM2 apps' : 'PM2 not available on this host'}</Empty>
        ) : (
          <TableShell>
            <table className="w-full min-w-[360px] border-collapse text-left text-xs">
              <thead>
                <tr className="border-b border-slate-800 text-[10px] uppercase tracking-wide text-slate-500">
                  <th className="px-2 py-2 font-medium">Name</th>
                  <th className="px-2 py-2 font-medium">Status</th>
                  <th className="px-2 py-2 font-medium">CPU</th>
                  <th className="px-2 py-2 font-medium">Mem</th>
                  <th className="px-2 py-2 font-medium">↻</th>
                  <th className="px-2 py-2 font-medium" />
                </tr>
              </thead>
              <tbody>
                {data.pm2.items.map((p, i) => (
                  <tr key={String(p.id ?? p.name ?? i)} className="border-b border-slate-800/60">
                    <td className="px-2 py-2 font-medium text-slate-200">{p.name ?? '—'}</td>
                    <td className={`px-2 py-2 font-medium ${statusTone(p.status)}`}>{p.status ?? '—'}</td>
                    <td className="px-2 py-2 font-mono text-slate-300">{p.cpu != null ? `${p.cpu}%` : '—'}</td>
                    <td className="px-2 py-2 font-mono text-slate-300">{p.memory ?? '—'}</td>
                    <td className="px-2 py-2 font-mono text-slate-400">{p.restarts ?? '—'}</td>
                    <td className="px-2 py-2 text-right">
                      {canPeek && p.name ? (
                        <button
                          type="button"
                          className="rounded px-1.5 py-0.5 text-[10px] font-medium text-sky-400/90 hover:bg-sky-500/10 hover:text-sky-300"
                          onClick={() => onPeekPm2(p.name!)}
                        >
                          Logs
                        </button>
                      ) : null}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </TableShell>
        )}
      </DashboardPanel>

      <DashboardPanel title="systemd watches" subtitle={`${data.systemd_watches.length} watched`} accent="disk">
        {data.systemd_watches.length === 0 ? (
          <Empty>No systemd watches — configure them below under Monitoring config</Empty>
        ) : (
          <TableShell>
            <table className="w-full min-w-[320px] border-collapse text-left text-xs">
              <thead>
                <tr className="border-b border-slate-800 text-[10px] uppercase tracking-wide text-slate-500">
                  <th className="px-2 py-2 font-medium">Unit</th>
                  <th className="px-2 py-2 font-medium">State</th>
                  <th className="px-2 py-2 font-medium">Health</th>
                  <th className="px-2 py-2 font-medium text-right">Logs</th>
                </tr>
              </thead>
              <tbody>
                {data.systemd_watches.map((w) => {
                  const state = w.live_state ?? w.last_state;
                  const ok = w.healthy ?? !w.is_down;
                  return (
                    <tr key={w.id} className="border-b border-slate-800/60">
                      <td className="px-2 py-2 font-mono text-slate-200">{w.unit}</td>
                      <td className={`px-2 py-2 font-medium ${statusTone(state)}`}>{state ?? '—'}</td>
                      <td className={`px-2 py-2 font-medium ${ok ? 'text-emerald-400' : 'text-red-400'}`}>
                        {ok ? 'OK' : 'Down'}
                      </td>
                      <td className="px-2 py-2 text-right">
                        {canPeek && w.unit ? (
                          <button
                            type="button"
                            className="rounded px-1.5 py-0.5 text-[10px] font-medium text-sky-400/90 hover:bg-sky-500/10 hover:text-sky-300"
                            onClick={() => onPeekJournal(w.unit)}
                          >
                            Journal
                          </button>
                        ) : null}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </TableShell>
        )}
      </DashboardPanel>

      <DashboardPanel
        title="Top processes"
        subtitle={data.host.recorded_at ? `as of ${new Date(data.host.recorded_at).toLocaleTimeString()}` : 'from last metric'}
        accent="ram"
      >
        {data.host.top_processes.length === 0 ? (
          <Empty>No process snapshot yet</Empty>
        ) : (
          <TableShell>
            <table className="w-full min-w-[280px] border-collapse text-left text-xs">
              <thead>
                <tr className="border-b border-slate-800 text-[10px] uppercase tracking-wide text-slate-500">
                  <th className="px-2 py-2 font-medium">PID</th>
                  <th className="px-2 py-2 font-medium">Command</th>
                  <th className="px-2 py-2 font-medium">CPU</th>
                  <th className="px-2 py-2 font-medium">Mem</th>
                </tr>
              </thead>
              <tbody>
                {data.host.top_processes.map((p, i) => (
                  <tr key={`${p.pid}-${i}`} className="border-b border-slate-800/60">
                    <td className="px-2 py-2 font-mono text-slate-500">{p.pid ?? '—'}</td>
                    <td className="px-2 py-2 font-medium text-slate-200">{p.comm ?? '—'}</td>
                    <td className="px-2 py-2 font-mono text-slate-300">{p.cpu != null ? `${p.cpu}%` : '—'}</td>
                    <td className="px-2 py-2 font-mono text-slate-300">{p.mem != null ? `${p.mem}%` : '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </TableShell>
        )}
      </DashboardPanel>

      {data.host.failed_services.length > 0 ? (
        <DashboardPanel title="Failed systemd services" subtitle="from last metric sample" accent="neutral" className="lg:col-span-2">
          <ul className="m-0 flex list-none flex-wrap gap-2 p-0">
            {data.host.failed_services.map((s) => (
              <li key={s} className="rounded border border-red-500/30 bg-red-500/10 px-2 py-1 font-mono text-[11px] text-red-300">
                {s}
              </li>
            ))}
          </ul>
        </DashboardPanel>
      ) : null}
    </div>
  );
}

interface Props {
  serverRef: string;
  refreshMs: number | false;
}

type PendingDockerAction = { action: DockerAction; name: string };

export function ServerRuntimePanels({ serverRef, refreshMs }: Props) {
  const { session, features } = useAuth();
  const queryClient = useQueryClient();
  const [peek, setPeek] = useState<LogPeekTarget | null>(null);
  const [pendingAction, setPendingAction] = useState<PendingDockerAction | null>(null);
  const [actingKey, setActingKey] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  const abilities = session?.abilities ?? [];
  const canActDocker =
    Boolean(features?.docker_monitoring) &&
    (abilities.includes('*') || abilities.includes('deploy') || abilities.includes('admin'));
  const canStream =
    Boolean(features?.docker_monitoring) &&
    (abilities.includes('*') || abilities.includes('deploy') || abilities.includes('admin'));

  const runtime = useQuery({
    queryKey: ['runtime', serverRef],
    queryFn: () => fetchServerRuntime(serverRef),
    enabled: Boolean(serverRef),
    refetchInterval: refreshMs,
  });

  const actionMutation = useMutation({
    mutationFn: ({ action, name }: { action: DockerAction; name: string }) =>
      runDockerAction(serverRef, action, name, name),
    onMutate: ({ action, name }) => {
      setActionError(null);
      setActingKey(`${name}:${action}`);
    },
    onSuccess: async () => {
      setActingKey(null);
      setPendingAction(null);
      await queryClient.invalidateQueries({ queryKey: ['runtime', serverRef] });
    },
    onError: (err) => {
      setActingKey(null);
      setActionError((err as Error).message || 'Docker action failed');
    },
  });

  const closePeek = useCallback(() => setPeek(null), []);

  const onDockerAction = useCallback((action: DockerAction, name: string) => {
    setActionError(null);
    setPendingAction({ action, name });
  }, []);

  if (runtime.isLoading) {
    return (
      <div className="grid gap-4 lg:grid-cols-2">
        {[0, 1, 2, 3].map((i) => (
          <div key={i} className="h-40 animate-pulse rounded-lg border border-slate-800 bg-slate-900/40" />
        ))}
      </div>
    );
  }

  if (runtime.error) {
    return (
      <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
        {(runtime.error as Error).message}
      </div>
    );
  }

  if (!runtime.data) return null;

  const peekTitle =
    peek?.kind === 'docker'
      ? `Docker · ${peek.name}`
      : peek?.kind === 'pm2'
        ? `PM2 · ${peek.name}`
        : peek?.kind === 'journal'
          ? `journal · ${peek.name}`
          : 'Logs';

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-end justify-between gap-2">
        <div>
          <h2 className="font-display m-0 text-sm font-semibold tracking-wide text-slate-200">Runtime</h2>
          <p className="m-0 mt-0.5 text-xs text-slate-500">
            Containers, PM2 workers, systemd watches, and host processes
            {runtime.data.live ? ' · live SSH inspect' : ''}
            {canActDocker ? ' · restart/start/stop/delete enabled' : ''}
          </p>
        </div>
        {runtime.data.skip_reason ? (
          <p className="m-0 max-w-md text-right text-[11px] text-amber-400/90">{runtime.data.skip_reason}</p>
        ) : null}
      </div>
      <RuntimeTables
        data={runtime.data}
        canActDocker={canActDocker && Boolean(runtime.data.live && runtime.data.docker_monitoring)}
        actingKey={actingKey}
        actionError={actionError}
        onPeekDocker={(name) => setPeek({ kind: 'docker', name })}
        onPeekPm2={(name) => setPeek({ kind: 'pm2', name })}
        onPeekJournal={(unit) => setPeek({ kind: 'journal', name: unit })}
        onDockerAction={onDockerAction}
      />

      <LogPeekModal
        open={peek != null}
        title={peekTitle}
        serverRef={serverRef}
        target={peek}
        canStream={canStream}
        onClose={closePeek}
      />

      <ConfirmActionModal
        open={pendingAction != null}
        title={
          pendingAction
            ? pendingAction.action === 'rm'
              ? 'Delete container'
              : `${actionButtonLabel(pendingAction.action)} container`
            : 'Confirm'
        }
        description={
          pendingAction
            ? pendingAction.action === 'rm'
              ? `This permanently removes “${pendingAction.name}” on the host (force-stops if running). Volumes and images are kept. Type the container name to continue.`
              : `This will ${pendingAction.action} “${pendingAction.name}” on the host via SSH. Type the container name to continue.`
            : ''
        }
        confirmLabel="Type"
        confirmText={pendingAction?.name ?? ''}
        confirmButtonLabel={
          pendingAction ? actionButtonLabel(pendingAction.action) : 'Confirm'
        }
        danger={
          pendingAction?.action === 'stop' ||
          pendingAction?.action === 'restart' ||
          pendingAction?.action === 'rm'
        }
        busy={actionMutation.isPending}
        onClose={() => {
          if (!actionMutation.isPending) setPendingAction(null);
        }}
        onConfirm={() => {
          if (!pendingAction) return;
          actionMutation.mutate(pendingAction);
        }}
      />
    </div>
  );
}
