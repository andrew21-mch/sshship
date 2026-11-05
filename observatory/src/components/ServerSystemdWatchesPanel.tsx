import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import {
  createSystemdWatch,
  deleteSystemdWatch,
  fetchSystemdWatches,
  toggleSystemdWatch,
} from '../api/client';
import { useAuth } from '../context/AuthContext';
import { DashboardPanel } from './DashboardPanel';
import { EmptyState } from './EmptyState';
import { LogPeekModal } from './LogPeekModal';

interface Props {
  serverRef: string;
}

export function ServerSystemdWatchesPanel({ serverRef }: Props) {
  const { session, features } = useAuth();
  const queryClient = useQueryClient();
  const canManage =
    (session?.abilities ?? []).includes('*') || (session?.abilities ?? []).includes('admin');
  const canPeek = Boolean(features?.docker_monitoring);
  const canStream =
    canPeek &&
    ((session?.abilities ?? []).includes('*') ||
      (session?.abilities ?? []).includes('deploy') ||
      (session?.abilities ?? []).includes('admin'));
  const [unit, setUnit] = useState('');
  const [formError, setFormError] = useState<string | null>(null);
  const [peekUnit, setPeekUnit] = useState<string | null>(null);

  const watches = useQuery({
    queryKey: ['systemd-watches', serverRef],
    queryFn: () => fetchSystemdWatches(serverRef),
    enabled: Boolean(serverRef),
  });

  const invalidate = async () => {
    await queryClient.invalidateQueries({ queryKey: ['systemd-watches', serverRef] });
    await queryClient.invalidateQueries({ queryKey: ['runtime', serverRef] });
  };

  const createMut = useMutation({
    mutationFn: () => createSystemdWatch(serverRef, unit),
    onSuccess: async () => {
      setUnit('');
      setFormError(null);
      await invalidate();
    },
    onError: (e) => setFormError((e as Error).message || 'Could not add watch'),
  });

  const toggleMut = useMutation({
    mutationFn: (id: number) => toggleSystemdWatch(serverRef, id),
    onSuccess: invalidate,
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) => deleteSystemdWatch(serverRef, id),
    onSuccess: invalidate,
  });

  const rows = watches.data?.data ?? [];

  return (
    <>
      <DashboardPanel
        id="watches"
        title="systemd watches"
        subtitle={`${rows.length} watched · alert when inactive`}
        accent="disk"
        menu={false}
      >
        {formError ? (
          <p className="mb-2 rounded border border-red-500/30 bg-red-500/10 px-2 py-1.5 text-[11px] text-red-300">
            {formError}
          </p>
        ) : null}

        {canManage ? (
          <form
            className="mb-3 flex flex-wrap items-end gap-2"
            onSubmit={(e) => {
              e.preventDefault();
              if (!unit.trim()) return;
              createMut.mutate();
            }}
          >
            <label className="min-w-[200px] flex-1 space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
              Unit name
              <input
                type="text"
                required
                maxLength={180}
                placeholder="nginx or mysql.service"
                className="block w-full rounded border border-slate-700 bg-slate-950 px-2 py-1.5 font-mono text-xs text-slate-200"
                value={unit}
                onChange={(e) => setUnit(e.target.value)}
              />
            </label>
            <button type="submit" className="btn-primary-sm" disabled={createMut.isPending}>
              {createMut.isPending ? 'Adding…' : 'Watch'}
            </button>
          </form>
        ) : null}

        {watches.isLoading ? (
          <p className="m-0 px-1 py-3 text-center text-xs text-slate-600">Loading watches…</p>
        ) : rows.length === 0 ? (
          <EmptyState
            accent="amber"
            title="No systemd watches"
            description="Watch nginx, mysql, or other units — critical alert only when that unit goes inactive."
          />
        ) : (
          <div className="observatory-scroll overflow-x-auto">
            <table className="w-full min-w-[360px] border-collapse text-left text-xs">
              <thead>
                <tr className="border-b border-slate-800 text-[10px] uppercase tracking-wide text-slate-500">
                  <th className="px-2 py-2 font-medium">Unit</th>
                  <th className="px-2 py-2 font-medium">State</th>
                  <th className="px-2 py-2 font-medium text-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((w) => (
                  <tr key={w.id} className="border-b border-slate-800/60">
                    <td className="px-2 py-2 font-mono text-slate-200">{w.unit}</td>
                    <td className="px-2 py-2">
                      <span className={w.is_down ? 'text-red-400' : w.enabled ? 'text-emerald-400' : 'text-slate-500'}>
                        {w.is_down ? 'Down' : w.enabled ? (w.last_state ?? 'OK') : 'Paused'}
                      </span>
                    </td>
                    <td className="px-2 py-2 text-right whitespace-nowrap">
                      {canPeek ? (
                        <button
                          type="button"
                          className="rounded px-1.5 py-0.5 text-[10px] font-medium text-sky-400/90 hover:bg-sky-500/10"
                          onClick={() => setPeekUnit(w.unit)}
                        >
                          Journal
                        </button>
                      ) : null}
                      {canManage ? (
                        <>
                          <button
                            type="button"
                            className="ml-1 rounded px-1.5 py-0.5 text-[10px] font-medium text-slate-400 hover:bg-slate-800"
                            disabled={toggleMut.isPending}
                            onClick={() => toggleMut.mutate(w.id)}
                          >
                            {w.enabled ? 'Pause' : 'Enable'}
                          </button>
                          <button
                            type="button"
                            className="ml-1 rounded px-1.5 py-0.5 text-[10px] font-medium text-red-400/90 hover:bg-red-500/10"
                            disabled={deleteMut.isPending}
                            onClick={() => {
                              if (confirm(`Stop watching ${w.unit}?`)) deleteMut.mutate(w.id);
                            }}
                          >
                            Remove
                          </button>
                        </>
                      ) : null}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </DashboardPanel>

      <LogPeekModal
        open={peekUnit != null}
        title={peekUnit ? `journal · ${peekUnit}` : 'Journal'}
        serverRef={serverRef}
        target={peekUnit ? { kind: 'journal', name: peekUnit } : null}
        canStream={canStream}
        onClose={() => setPeekUnit(null)}
      />
    </>
  );
}
