import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { createAlertMute, deleteAlertMute, fetchAlertMutes } from '../api/client';
import type { AlertMuteScope } from '../api/types';
import { ApiError } from '../api/errors';

const SCOPES: AlertMuteScope[] = ['all', 'uptime', 'infra', 'project_health'];

function fromDatetimeLocal(value: string): string | null {
  if (!value.trim()) return null;
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return null;
  return d.toISOString();
}

export function AlertMutePage() {
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['alert-mutes'], queryFn: fetchAlertMutes });

  const [scope, setScope] = useState<AlertMuteScope>('all');
  const [startsAt, setStartsAt] = useState('');
  const [endsAt, setEndsAt] = useState('');
  const [reason, setReason] = useState('');
  const [teamWide, setTeamWide] = useState(false);
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const createMutation = useMutation({
    mutationFn: createAlertMute,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Mute created.');
      setError(null);
      setReason('');
      setStartsAt('');
      setEndsAt('');
      setTeamWide(false);
      await queryClient.invalidateQueries({ queryKey: ['alert-mutes'] });
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const deleteMutation = useMutation({
    mutationFn: deleteAlertMute,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Mute removed.');
      setError(null);
      await queryClient.invalidateQueries({ queryKey: ['alert-mutes'] });
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    const ends = fromDatetimeLocal(endsAt);
    if (!ends) {
      setError('End time is required.');
      return;
    }
    const starts = fromDatetimeLocal(startsAt);
    createMutation.mutate({
      scope,
      ends_at: ends,
      starts_at: starts ?? undefined,
      reason: reason.trim() || null,
      team_wide: teamWide,
    });
  };

  if (query.isLoading) {
    return <p className="text-sm text-slate-400">Loading mute windows…</p>;
  }

  const windows = query.data?.windows ?? [];

  return (
    <div className="page fade-in max-w-2xl space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Alert mutes</h1>
          <p className="mt-1 text-sm text-slate-500">Scoped quiet windows for uptime, infra, or all alerts</p>
        </div>
        <div className="flex flex-wrap gap-3">
          <Link to="/settings/alerts" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
            Alert delivery
          </Link>
          <Link to="/account" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
            ← Account
          </Link>
        </div>
      </div>

      {query.data?.mute_until ? (
        <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
          Personal mute until {new Date(query.data.mute_until).toLocaleString()}. Clear it on{' '}
          <Link to="/settings/alerts" className="text-sky-300 no-underline hover:text-sky-200">
            Alert delivery
          </Link>
          .
        </div>
      ) : null}

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{error}</div>
      ) : null}
      {status ? (
        <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
          {status}
        </div>
      ) : null}

      {query.error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
          {(query.error as Error).message}
        </div>
      ) : null}

      <div className="panel space-y-3">
        <p className="panel-title">Active & upcoming</p>
        {windows.length === 0 ? (
          <p className="m-0 text-sm text-slate-500">No mute windows.</p>
        ) : (
          <ul className="m-0 list-none space-y-2 p-0">
            {windows.map((w) => (
              <li
                key={w.id}
                className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-slate-700/80 px-3 py-2 text-sm text-slate-300"
              >
                <span>
                  <span className="capitalize">{w.scope.replace('_', ' ')}</span>
                  {w.team_id ? <span className="ml-2 text-xs text-sky-400">team</span> : null}
                  {w.active ? <span className="ml-2 text-xs text-emerald-400">active</span> : null}
                  <span className="ml-2 text-xs text-slate-500">
                    {w.starts_at ? new Date(w.starts_at).toLocaleString() : '—'} →{' '}
                    {w.ends_at ? new Date(w.ends_at).toLocaleString() : '—'}
                  </span>
                  {w.reason ? <span className="ml-2 text-xs text-slate-500">· {w.reason}</span> : null}
                </span>
                <button
                  type="button"
                  className="btn-secondary text-xs text-red-300"
                  disabled={deleteMutation.isPending}
                  onClick={() => deleteMutation.mutate(w.id)}
                >
                  Remove
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>

      <form onSubmit={onSubmit} className="panel space-y-4">
        <p className="panel-title">New mute window</p>
        <div>
          <label className="field-label" htmlFor="mute-scope">
            Scope
          </label>
          <select
            id="mute-scope"
            className="field"
            value={scope}
            onChange={(e) => setScope(e.target.value as AlertMuteScope)}
          >
            {SCOPES.map((s) => (
              <option key={s} value={s}>
                {s.replace('_', ' ')}
              </option>
            ))}
          </select>
        </div>
        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="field-label" htmlFor="mute-starts">
              Starts (optional)
            </label>
            <input
              id="mute-starts"
              className="field"
              type="datetime-local"
              value={startsAt}
              onChange={(e) => setStartsAt(e.target.value)}
            />
          </div>
          <div>
            <label className="field-label" htmlFor="mute-ends">
              Ends
            </label>
            <input
              id="mute-ends"
              className="field"
              type="datetime-local"
              value={endsAt}
              onChange={(e) => setEndsAt(e.target.value)}
              required
            />
          </div>
        </div>
        <div>
          <label className="field-label" htmlFor="mute-reason">
            Reason (optional)
          </label>
          <input
            id="mute-reason"
            className="field"
            value={reason}
            onChange={(e) => setReason(e.target.value)}
          />
        </div>
        <label className="flex items-center gap-2 text-sm text-slate-300">
          <input type="checkbox" checked={teamWide} onChange={(e) => setTeamWide(e.target.checked)} />
          Team-wide (admins only)
        </label>
        <button type="submit" className="btn-primary" disabled={createMutation.isPending}>
          {createMutation.isPending ? 'Creating…' : 'Create mute'}
        </button>
      </form>
    </div>
  );
}
