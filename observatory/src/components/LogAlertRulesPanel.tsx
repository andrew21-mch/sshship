import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { createLogAlert, deleteLogAlert, fetchLogAlerts, toggleLogAlert } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { DashboardPanel } from './DashboardPanel';
import { EmptyState } from './EmptyState';

interface Props {
  serverRef: string;
}

export function LogAlertRulesPanel({ serverRef }: Props) {
  const { features, session } = useAuth();
  const queryClient = useQueryClient();
  const canManage =
    (session?.abilities ?? []).includes('*') || (session?.abilities ?? []).includes('admin');
  const enabled = Boolean(features?.docker_monitoring);
  const [showForm, setShowForm] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [source, setSource] = useState<'docker' | 'pm2' | 'systemd'>('docker');
  const [target, setTarget] = useState('');
  const [pattern, setPattern] = useState('ERROR');
  const [windowMinutes, setWindowMinutes] = useState(5);
  const [thresholdCount, setThresholdCount] = useState(3);
  const [cooldown, setCooldown] = useState(30);

  const rules = useQuery({
    queryKey: ['log-alerts', serverRef],
    queryFn: () => fetchLogAlerts(serverRef),
    enabled: Boolean(serverRef) && enabled,
  });

  const invalidate = () => queryClient.invalidateQueries({ queryKey: ['log-alerts', serverRef] });

  const createMut = useMutation({
    mutationFn: () =>
      createLogAlert(serverRef, {
        source,
        target,
        pattern,
        window_minutes: windowMinutes,
        threshold_count: thresholdCount,
        cooldown_minutes: cooldown,
        notify_email: true,
      }),
    onSuccess: async () => {
      setShowForm(false);
      setFormError(null);
      setTarget('');
      await invalidate();
    },
    onError: (e) => setFormError((e as Error).message || 'Could not create log alert'),
  });

  const toggleMut = useMutation({
    mutationFn: (id: number) => toggleLogAlert(serverRef, id),
    onSuccess: invalidate,
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) => deleteLogAlert(serverRef, id),
    onSuccess: invalidate,
  });

  if (!enabled) {
    return (
      <DashboardPanel id="log-alerts" title="Log alerts" subtitle="Pro+ docker monitoring" accent="neutral" menu={false}>
        <p className="m-0 px-1 py-3 text-center text-xs text-slate-600">
          Log-pattern alerts need the Docker monitoring plan feature.
        </p>
      </DashboardPanel>
    );
  }

  const rows = rules.data?.data ?? [];

  return (
    <DashboardPanel
      id="log-alerts"
      title="Log alerts"
      subtitle={`${rows.length} pattern rule${rows.length === 1 ? '' : 's'}`}
      accent="io"
      menu={false}
      actions={
        canManage ? (
          <button type="button" className="btn-secondary-sm" onClick={() => setShowForm((v) => !v)}>
            {showForm ? 'Cancel' : '+ Add rule'}
          </button>
        ) : null
      }
    >
      {formError ? (
        <p className="mb-2 rounded border border-red-500/30 bg-red-500/10 px-2 py-1.5 text-[11px] text-red-300">
          {formError}
        </p>
      ) : null}

      {showForm && canManage ? (
        <form
          className="mb-3 flex flex-wrap items-end gap-2 rounded border border-slate-800 bg-slate-950/40 p-3"
          onSubmit={(e) => {
            e.preventDefault();
            createMut.mutate();
          }}
        >
          <label className="space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            Source
            <select
              className="block rounded border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-200"
              value={source}
              onChange={(e) => setSource(e.target.value as typeof source)}
            >
              <option value="docker">Docker</option>
              <option value="pm2">PM2</option>
              <option value="systemd">systemd</option>
            </select>
          </label>
          <label className="min-w-[140px] flex-1 space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            Target
            <input
              required
              maxLength={200}
              placeholder={source === 'docker' ? 'container' : source === 'pm2' ? 'process' : 'unit'}
              className="block w-full rounded border border-slate-700 bg-slate-950 px-2 py-1.5 font-mono text-xs text-slate-200"
              value={target}
              onChange={(e) => setTarget(e.target.value)}
            />
          </label>
          <label className="min-w-[120px] flex-1 space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            Pattern
            <input
              required
              maxLength={200}
              className="block w-full rounded border border-slate-700 bg-slate-950 px-2 py-1.5 font-mono text-xs text-slate-200"
              value={pattern}
              onChange={(e) => setPattern(e.target.value)}
            />
          </label>
          <label className="space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            Window
            <input
              type="number"
              min={1}
              max={60}
              className="block w-16 rounded border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-200"
              value={windowMinutes}
              onChange={(e) => setWindowMinutes(Number(e.target.value))}
            />
          </label>
          <label className="space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            Count
            <input
              type="number"
              min={1}
              max={5000}
              className="block w-16 rounded border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-200"
              value={thresholdCount}
              onChange={(e) => setThresholdCount(Number(e.target.value))}
            />
          </label>
          <label className="space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            Cooldown
            <input
              type="number"
              min={5}
              max={1440}
              className="block w-16 rounded border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-200"
              value={cooldown}
              onChange={(e) => setCooldown(Number(e.target.value))}
            />
          </label>
          <button type="submit" className="btn-primary-sm" disabled={createMut.isPending}>
            {createMut.isPending ? 'Saving…' : 'Save'}
          </button>
        </form>
      ) : null}

      {rules.isLoading ? (
        <p className="m-0 px-1 py-3 text-center text-xs text-slate-600">Loading…</p>
      ) : rows.length === 0 ? (
        <EmptyState
          accent="fuchsia"
          title="No log alerts"
          description="Fire when a pattern like ERROR or OOM shows up N times in Docker, PM2, or journal logs."
          action={
            canManage ? (
              <button type="button" className="btn-primary-sm" onClick={() => setShowForm(true)}>
                Add log alert
              </button>
            ) : undefined
          }
        />
      ) : (
        <div className="observatory-scroll overflow-x-auto">
          <table className="w-full min-w-[420px] border-collapse text-left text-xs">
            <thead>
              <tr className="border-b border-slate-800 text-[10px] uppercase tracking-wide text-slate-500">
                <th className="px-2 py-2 font-medium">Rule</th>
                <th className="px-2 py-2 font-medium">Window</th>
                <th className="px-2 py-2 font-medium text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((rule) => (
                <tr key={rule.id} className="border-b border-slate-800/60">
                  <td className="px-2 py-2">
                    <span className="inline-flex items-center gap-2">
                      <span
                        className={`h-1.5 w-1.5 rounded-full ${rule.enabled ? 'bg-emerald-400' : 'bg-slate-600'}`}
                      />
                      <span className="text-slate-300">
                        <span className="font-medium text-slate-200">{rule.source}</span>
                        <span className="text-slate-600"> · </span>
                        <code className="text-slate-400">{rule.target}</code>
                        <span className="text-slate-600"> · </span>
                        <code className="text-amber-300/90">{rule.pattern}</code>
                      </span>
                    </span>
                  </td>
                  <td className="px-2 py-2 text-slate-500">
                    {rule.threshold_count}× / {rule.window_minutes}m
                  </td>
                  <td className="px-2 py-2 text-right whitespace-nowrap">
                    {canManage ? (
                      <>
                        <button
                          type="button"
                          className="rounded px-1.5 py-0.5 text-[10px] font-medium text-slate-400 hover:bg-slate-800"
                          disabled={toggleMut.isPending}
                          onClick={() => toggleMut.mutate(rule.id)}
                        >
                          {rule.enabled ? 'Pause' : 'Enable'}
                        </button>
                        <button
                          type="button"
                          className="ml-1 rounded px-1.5 py-0.5 text-[10px] font-medium text-red-400/90 hover:bg-red-500/10"
                          disabled={deleteMut.isPending}
                          onClick={() => {
                            if (confirm('Delete this log alert?')) deleteMut.mutate(rule.id);
                          }}
                        >
                          Delete
                        </button>
                      </>
                    ) : (
                      <span className="text-slate-600">—</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </DashboardPanel>
  );
}
