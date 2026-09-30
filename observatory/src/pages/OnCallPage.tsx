import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { fetchOnCall, updateOnCall } from '../api/client';
import { ApiError } from '../api/errors';

const CHANNELS = ['email', 'slack', 'discord'] as const;

export function OnCallPage() {
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['on-call'], queryFn: fetchOnCall });

  const [enabled, setEnabled] = useState(false);
  const [primaryId, setPrimaryId] = useState<number | ''>('');
  const [backupId, setBackupId] = useState<number | ''>('');
  const [timezone, setTimezone] = useState('UTC');
  const [escalation, setEscalation] = useState(15);
  const [channels, setChannels] = useState<Array<(typeof CHANNELS)[number]>>(['email']);
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const oc = query.data?.on_call;
    if (!oc) return;
    setEnabled(oc.enabled);
    setPrimaryId(oc.primary_user_id ?? '');
    setBackupId(oc.backup_user_id ?? '');
    setTimezone(oc.timezone || 'UTC');
    setEscalation(oc.escalation_minutes);
    setChannels(oc.notify_channels.length ? oc.notify_channels : ['email']);
  }, [query.data]);

  const mutation = useMutation({
    mutationFn: updateOnCall,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Saved.');
      setError(null);
      await queryClient.invalidateQueries({ queryKey: ['on-call'] });
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const toggleChannel = (ch: (typeof CHANNELS)[number]) => {
    setChannels((prev) => (prev.includes(ch) ? prev.filter((c) => c !== ch) : [...prev, ch]));
  };

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    mutation.mutate({
      enabled,
      primary_user_id: primaryId === '' ? null : Number(primaryId),
      backup_user_id: backupId === '' ? null : Number(backupId),
      timezone,
      escalation_minutes: escalation,
      notify_channels: channels.length ? channels : ['email'],
    });
  };

  if (query.isLoading) {
    return <p className="text-sm text-slate-400">Loading on-call…</p>;
  }

  const members = query.data?.members ?? [];
  const requiresTeam = Boolean(query.data?.requires_team);

  return (
    <div className="page fade-in max-w-2xl space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">On-call</h1>
          <p className="mt-1 text-sm text-slate-500">Primary / backup contacts and escalation for this workspace</p>
        </div>
        <Link to="/account" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
          ← Account
        </Link>
      </div>

      {requiresTeam ? (
        <div className="panel">
          <p className="m-0 text-sm text-slate-400">
            {query.data?.message ?? 'On-call requires a team workspace. Switch to a team in the main dashboard.'}
          </p>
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

      {!requiresTeam ? (
        <form onSubmit={onSubmit} className="panel space-y-4">
          <label className="flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" checked={enabled} onChange={(e) => setEnabled(e.target.checked)} />
            Enable on-call routing
          </label>

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="field-label" htmlFor="primary">
                Primary
              </label>
              <select
                id="primary"
                className="field"
                value={primaryId === '' ? '' : String(primaryId)}
                onChange={(e) => setPrimaryId(e.target.value ? Number(e.target.value) : '')}
              >
                <option value="">Unassigned</option>
                {members.map((m) => (
                  <option key={m.id} value={m.id}>
                    {m.name} ({m.email})
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="field-label" htmlFor="backup">
                Backup
              </label>
              <select
                id="backup"
                className="field"
                value={backupId === '' ? '' : String(backupId)}
                onChange={(e) => setBackupId(e.target.value ? Number(e.target.value) : '')}
              >
                <option value="">Unassigned</option>
                {members.map((m) => (
                  <option key={m.id} value={m.id}>
                    {m.name} ({m.email})
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="field-label" htmlFor="tz">
                Timezone
              </label>
              <input
                id="tz"
                className="field"
                value={timezone}
                onChange={(e) => setTimezone(e.target.value)}
                placeholder="UTC"
              />
            </div>
            <div>
              <label className="field-label" htmlFor="esc">
                Escalate after (minutes)
              </label>
              <input
                id="esc"
                className="field"
                type="number"
                min={5}
                max={240}
                value={escalation}
                onChange={(e) => setEscalation(Number(e.target.value))}
              />
            </div>
          </div>

          <fieldset className="m-0 space-y-2 border-0 p-0">
            <legend className="field-label mb-1">Notify via</legend>
            {CHANNELS.map((ch) => (
              <label key={ch} className="flex items-center gap-2 text-sm capitalize text-slate-300">
                <input type="checkbox" checked={channels.includes(ch)} onChange={() => toggleChannel(ch)} />
                {ch}
              </label>
            ))}
          </fieldset>

          <button type="submit" className="btn-primary" disabled={mutation.isPending}>
            {mutation.isPending ? 'Saving…' : 'Save on-call'}
          </button>
        </form>
      ) : null}
    </div>
  );
}
