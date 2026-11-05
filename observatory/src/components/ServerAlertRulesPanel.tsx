import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import {
  createAlertRule,
  deleteAlertRule,
  fetchAlertRules,
  toggleAlertRule,
} from '../api/client';
import { useAuth } from '../context/AuthContext';
import { DashboardPanel } from './DashboardPanel';
import { EmptyState } from './EmptyState';

const METRICS = [
  { value: 'cpu', label: 'CPU' },
  { value: 'ram', label: 'RAM' },
  { value: 'disk', label: 'Disk' },
  { value: 'cpu_iowait', label: 'CPU IOwait' },
  { value: 'cpu_steal', label: 'CPU Steal' },
  { value: 'net_rx', label: 'Net RX' },
  { value: 'net_tx', label: 'Net TX' },
  { value: 'disk_read', label: 'Disk Read' },
  { value: 'disk_write', label: 'Disk Write' },
] as const;

interface Props {
  serverRef: string;
}

export function ServerAlertRulesPanel({ serverRef }: Props) {
  const { features, session } = useAuth();
  const queryClient = useQueryClient();
  const canManage =
    (session?.abilities ?? []).includes('*') || (session?.abilities ?? []).includes('admin');
  const alertsEnabled = Boolean(features?.alerts ?? features?.metrics);
  const [showForm, setShowForm] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [metric, setMetric] = useState('cpu');
  const [operator, setOperator] = useState('gt');
  const [threshold, setThreshold] = useState(80);
  const [cooldown, setCooldown] = useState(60);
  const [windowMinutes, setWindowMinutes] = useState(5);
  const [breachCount, setBreachCount] = useState(3);

  const rules = useQuery({
    queryKey: ['alert-rules', serverRef],
    queryFn: () => fetchAlertRules(serverRef),
    enabled: Boolean(serverRef) && alertsEnabled,
  });

  const invalidate = () => queryClient.invalidateQueries({ queryKey: ['alert-rules', serverRef] });

  const createMut = useMutation({
    mutationFn: () =>
      createAlertRule(serverRef, {
        metric,
        operator,
        threshold,
        cooldown_minutes: cooldown,
        window_minutes: windowMinutes,
        breach_count: breachCount,
        notify_email: true,
      }),
    onSuccess: async () => {
      setFormError(null);
      setShowForm(false);
      await invalidate();
    },
    onError: (e) => setFormError((e as Error).message || 'Could not create rule'),
  });

  const toggleMut = useMutation({
    mutationFn: (id: number) => toggleAlertRule(serverRef, id),
    onSuccess: invalidate,
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) => deleteAlertRule(serverRef, id),
    onSuccess: invalidate,
  });

  if (!alertsEnabled) {
    return (
      <DashboardPanel id="rules" title="Alert rules" subtitle="Requires a plan with alerts" accent="neutral">
        <p className="m-0 px-1 py-3 text-center text-xs text-slate-600">Upgrade to enable threshold alerts.</p>
      </DashboardPanel>
    );
  }

  const rows = rules.data?.data ?? [];

  return (
    <DashboardPanel
      id="rules"
      title="Alert rules"
      subtitle={`${rows.length} rule${rows.length === 1 ? '' : 's'}`}
      accent="cpu"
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
            Metric
            <select
              className="block rounded border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-200"
              value={metric}
              onChange={(e) => setMetric(e.target.value)}
            >
              {METRICS.map((m) => (
                <option key={m.value} value={m.value}>
                  {m.label}
                </option>
              ))}
            </select>
          </label>
          <label className="space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            When
            <select
              className="block rounded border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-200"
              value={operator}
              onChange={(e) => setOperator(e.target.value)}
            >
              <option value="gt">above</option>
              <option value="lt">below</option>
            </select>
          </label>
          <label className="space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            Threshold
            <input
              type="number"
              min={1}
              max={99}
              className="block w-20 rounded border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-200"
              value={threshold}
              onChange={(e) => setThreshold(Number(e.target.value))}
            />
          </label>
          <label className="space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            Window
            <input
              type="number"
              min={1}
              max={120}
              className="block w-16 rounded border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-200"
              value={windowMinutes}
              onChange={(e) => setWindowMinutes(Number(e.target.value))}
            />
          </label>
          <label className="space-y-1 text-[10px] uppercase tracking-wider text-slate-500">
            Breaches
            <input
              type="number"
              min={1}
              max={120}
              className="block w-16 rounded border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-200"
              value={breachCount}
              onChange={(e) => setBreachCount(Number(e.target.value))}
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
        <p className="m-0 px-1 py-3 text-center text-xs text-slate-600">Loading rules…</p>
      ) : rows.length === 0 ? (
        <EmptyState
          accent="emerald"
          title="No alert rules yet"
          description="Alert when CPU, RAM, or disk crosses a threshold for several minutes."
          action={
            canManage ? (
              <button type="button" className="btn-primary-sm" onClick={() => setShowForm(true)}>
                Add first rule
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
                <th className="px-2 py-2 font-medium">Cooldown</th>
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
                      <code className="text-slate-200">{rule.label}</code>
                    </span>
                  </td>
                  <td className="px-2 py-2 text-slate-500">{rule.cooldown_minutes}m</td>
                  <td className="px-2 py-2 text-right whitespace-nowrap">
                    {canManage ? (
                      <>
                        <button
                          type="button"
                          className="rounded px-1.5 py-0.5 text-[10px] font-medium text-slate-400 hover:bg-slate-800 hover:text-slate-200"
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
                            if (confirm('Delete this alert rule?')) deleteMut.mutate(rule.id);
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
