import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import {
  acknowledgeOnCallEscalation,
  createOnCallOverride,
  createOnCallRotation,
  deleteOnCallOverride,
  deleteOnCallRotation,
  fetchOnCall,
  updateOnCall,
} from '../api/client';
import type { OnCallChannel } from '../api/types';
import { ApiError } from '../api/errors';

const CHANNELS: OnCallChannel[] = ['email', 'slack', 'discord', 'pagerduty', 'opsgenie', 'webhook', 'sms', 'whatsapp', 'telegram', 'push'];

function fromDatetimeLocal(value: string): string | null {
  if (!value.trim()) return null;
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return null;
  return d.toISOString();
}

export function OnCallPage() {
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['on-call'], queryFn: fetchOnCall });

  const [enabled, setEnabled] = useState(false);
  const [primaryId, setPrimaryId] = useState<number | ''>('');
  const [backupId, setBackupId] = useState<number | ''>('');
  const [activeRotationId, setActiveRotationId] = useState<number | ''>('');
  const [timezone, setTimezone] = useState('UTC');
  const [escalation, setEscalation] = useState(15);
  const [channels, setChannels] = useState<OnCallChannel[]>(['email']);
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const [rotName, setRotName] = useState('');
  const [rotMembers, setRotMembers] = useState<number[]>([]);
  const [rotDays, setRotDays] = useState(7);
  const [rotHandoffTime, setRotHandoffTime] = useState('09:00');

  const [ovUserId, setOvUserId] = useState<number | ''>('');
  const [ovStarts, setOvStarts] = useState('');
  const [ovEnds, setOvEnds] = useState('');
  const [ovReason, setOvReason] = useState('');

  useEffect(() => {
    const oc = query.data?.on_call;
    if (!oc) return;
    setEnabled(oc.enabled);
    setPrimaryId(oc.primary_user_id ?? '');
    setBackupId(oc.backup_user_id ?? '');
    setActiveRotationId(oc.active_rotation_id ?? '');
    setTimezone(oc.timezone || 'UTC');
    setEscalation(oc.escalation_minutes);
    setChannels(oc.notify_channels.length ? oc.notify_channels : ['email']);
  }, [query.data]);

  const invalidate = async () => {
    await queryClient.invalidateQueries({ queryKey: ['on-call'] });
  };

  const mutation = useMutation({
    mutationFn: updateOnCall,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Saved.');
      setError(null);
      await invalidate();
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const rotationMutation = useMutation({
    mutationFn: createOnCallRotation,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Rotation created.');
      setError(null);
      setRotName('');
      setRotMembers([]);
      await invalidate();
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const deleteRotationMutation = useMutation({
    mutationFn: deleteOnCallRotation,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Rotation deleted.');
      setError(null);
      await invalidate();
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const overrideMutation = useMutation({
    mutationFn: createOnCallOverride,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Override created.');
      setError(null);
      setOvUserId('');
      setOvStarts('');
      setOvEnds('');
      setOvReason('');
      await invalidate();
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const deleteOverrideMutation = useMutation({
    mutationFn: deleteOnCallOverride,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Override removed.');
      setError(null);
      await invalidate();
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const ackMutation = useMutation({
    mutationFn: acknowledgeOnCallEscalation,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Acknowledged.');
      setError(null);
      await invalidate();
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const toggleChannel = (ch: OnCallChannel) => {
    setChannels((prev) => (prev.includes(ch) ? prev.filter((c) => c !== ch) : [...prev, ch]));
  };

  const toggleRotMember = (id: number) => {
    setRotMembers((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    mutation.mutate({
      enabled,
      primary_user_id: primaryId === '' ? null : Number(primaryId),
      backup_user_id: backupId === '' ? null : Number(backupId),
      active_rotation_id: activeRotationId === '' ? null : Number(activeRotationId),
      timezone,
      escalation_minutes: escalation,
      notify_channels: channels.length ? channels : ['email'],
    });
  };

  const onCreateRotation = (e: FormEvent) => {
    e.preventDefault();
    if (!rotName.trim() || rotMembers.length === 0) {
      setError('Rotation name and at least one member are required.');
      return;
    }
    rotationMutation.mutate({
      name: rotName.trim(),
      timezone,
      rotation_days: rotDays,
      handoff_time: rotHandoffTime,
      member_user_ids: rotMembers,
      enabled: true,
    });
  };

  const onCreateOverride = (e: FormEvent) => {
    e.preventDefault();
    const starts = fromDatetimeLocal(ovStarts);
    const ends = fromDatetimeLocal(ovEnds);
    if (ovUserId === '' || !starts || !ends) {
      setError('Override user, start, and end are required.');
      return;
    }
    overrideMutation.mutate({
      user_id: Number(ovUserId),
      starts_at: starts,
      ends_at: ends,
      reason: ovReason.trim() || null,
    });
  };

  if (query.isLoading) {
    return <p className="text-sm text-slate-400">Loading on-call…</p>;
  }

  const members = query.data?.members ?? [];
  const rotations = query.data?.rotations ?? [];
  const overrides = query.data?.overrides ?? [];
  const escalations = query.data?.open_escalations ?? [];
  const requiresTeam = Boolean(query.data?.requires_team);
  const currentName = query.data?.on_call?.current_user_name;

  return (
    <div className="page fade-in max-w-2xl space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">On-call</h1>
          <p className="mt-1 text-sm text-slate-500">
            Rotations, overrides, and escalation for this workspace
            {currentName ? ` · now: ${currentName}` : ''}
          </p>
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
        <>
          {escalations.length > 0 ? (
            <div className="panel space-y-3">
              <p className="panel-title">Open escalations</p>
              <ul className="m-0 list-none space-y-3 p-0">
                {escalations.map((esc) => (
                  <li key={esc.id} className="rounded-md border border-slate-700/80 bg-slate-900/40 px-3 py-2">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                      <div>
                        <p className="m-0 text-sm font-medium text-slate-100">{esc.title}</p>
                        {esc.body ? <p className="m-0 mt-1 text-xs text-slate-500">{esc.body}</p> : null}
                        <p className="m-0 mt-1 text-xs text-slate-600">
                          {esc.source_type}
                          {esc.backup_notified_at ? ' · backup notified' : ''}
                          {esc.created_at ? ` · ${new Date(esc.created_at).toLocaleString()}` : ''}
                        </p>
                      </div>
                      <button
                        type="button"
                        className="btn-primary text-xs"
                        disabled={ackMutation.isPending || Boolean(esc.acknowledged_at)}
                        onClick={() => ackMutation.mutate(esc.id)}
                      >
                        {esc.acknowledged_at ? 'Acked' : 'Ack'}
                      </button>
                    </div>
                  </li>
                ))}
              </ul>
            </div>
          ) : null}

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

            <div>
              <label className="field-label" htmlFor="active-rotation">
                Active rotation
              </label>
              <select
                id="active-rotation"
                className="field"
                value={activeRotationId === '' ? '' : String(activeRotationId)}
                onChange={(e) => setActiveRotationId(e.target.value ? Number(e.target.value) : '')}
              >
                <option value="">None (use primary/backup)</option>
                {rotations.map((r) => (
                  <option key={r.id} value={r.id}>
                    {r.name}
                    {!r.enabled ? ' (disabled)' : ''}
                  </option>
                ))}
              </select>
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

          <div className="panel space-y-4">
            <p className="panel-title">Rotations</p>
            {rotations.length === 0 ? (
              <p className="m-0 text-sm text-slate-500">No rotations yet.</p>
            ) : (
              <ul className="m-0 list-none space-y-2 p-0">
                {rotations.map((r) => (
                  <li
                    key={r.id}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-slate-700/80 px-3 py-2 text-sm text-slate-300"
                  >
                    <span>
                      {r.name}
                      <span className="ml-2 text-xs text-slate-500">
                        {r.rotation_days}d · {r.members.map((m) => m.name ?? m.user_id).join(', ')}
                      </span>
                    </span>
                    <button
                      type="button"
                      className="btn-secondary text-xs text-red-300"
                      disabled={deleteRotationMutation.isPending}
                      onClick={() => {
                        if (window.confirm(`Delete rotation “${r.name}”?`)) {
                          deleteRotationMutation.mutate(r.id);
                        }
                      }}
                    >
                      Delete
                    </button>
                  </li>
                ))}
              </ul>
            )}

            <form onSubmit={onCreateRotation} className="space-y-3 border-t border-slate-700/60 pt-4">
              <p className="m-0 text-xs font-medium uppercase tracking-wide text-slate-500">New rotation</p>
              <div>
                <label className="field-label" htmlFor="rot-name">
                  Name
                </label>
                <input
                  id="rot-name"
                  className="field"
                  value={rotName}
                  onChange={(e) => setRotName(e.target.value)}
                  required
                />
              </div>
              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="field-label" htmlFor="rot-days">
                    Rotation days
                  </label>
                  <input
                    id="rot-days"
                    className="field"
                    type="number"
                    min={1}
                    max={28}
                    value={rotDays}
                    onChange={(e) => setRotDays(Number(e.target.value))}
                  />
                </div>
                <div>
                  <label className="field-label" htmlFor="rot-handoff">
                    Handoff time
                  </label>
                  <input
                    id="rot-handoff"
                    className="field"
                    value={rotHandoffTime}
                    onChange={(e) => setRotHandoffTime(e.target.value)}
                    placeholder="09:00"
                  />
                </div>
              </div>
              <fieldset className="m-0 space-y-2 border-0 p-0">
                <legend className="field-label mb-1">Members (order = rotation order)</legend>
                {members.map((m) => (
                  <label key={m.id} className="flex items-center gap-2 text-sm text-slate-300">
                    <input
                      type="checkbox"
                      checked={rotMembers.includes(m.id)}
                      onChange={() => toggleRotMember(m.id)}
                    />
                    {m.name}
                  </label>
                ))}
              </fieldset>
              <button type="submit" className="btn-primary" disabled={rotationMutation.isPending}>
                {rotationMutation.isPending ? 'Creating…' : 'Create rotation'}
              </button>
            </form>
          </div>

          <div className="panel space-y-4">
            <p className="panel-title">Overrides</p>
            {overrides.length === 0 ? (
              <p className="m-0 text-sm text-slate-500">No upcoming overrides.</p>
            ) : (
              <ul className="m-0 list-none space-y-2 p-0">
                {overrides.map((o) => (
                  <li
                    key={o.id}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-slate-700/80 px-3 py-2 text-sm text-slate-300"
                  >
                    <span>
                      {o.user_name ?? o.user_id}
                      {o.active ? <span className="ml-2 text-xs text-emerald-400">active</span> : null}
                      <span className="ml-2 text-xs text-slate-500">
                        {o.starts_at ? new Date(o.starts_at).toLocaleString() : '—'} →{' '}
                        {o.ends_at ? new Date(o.ends_at).toLocaleString() : '—'}
                      </span>
                    </span>
                    <button
                      type="button"
                      className="btn-secondary text-xs text-red-300"
                      disabled={deleteOverrideMutation.isPending}
                      onClick={() => deleteOverrideMutation.mutate(o.id)}
                    >
                      Remove
                    </button>
                  </li>
                ))}
              </ul>
            )}

            <form onSubmit={onCreateOverride} className="space-y-3 border-t border-slate-700/60 pt-4">
              <p className="m-0 text-xs font-medium uppercase tracking-wide text-slate-500">New override</p>
              <div>
                <label className="field-label" htmlFor="ov-user">
                  User
                </label>
                <select
                  id="ov-user"
                  className="field"
                  value={ovUserId === '' ? '' : String(ovUserId)}
                  onChange={(e) => setOvUserId(e.target.value ? Number(e.target.value) : '')}
                  required
                >
                  <option value="">Select member</option>
                  {members.map((m) => (
                    <option key={m.id} value={m.id}>
                      {m.name}
                    </option>
                  ))}
                </select>
              </div>
              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="field-label" htmlFor="ov-starts">
                    Starts
                  </label>
                  <input
                    id="ov-starts"
                    className="field"
                    type="datetime-local"
                    value={ovStarts}
                    onChange={(e) => setOvStarts(e.target.value)}
                    required
                  />
                </div>
                <div>
                  <label className="field-label" htmlFor="ov-ends">
                    Ends
                  </label>
                  <input
                    id="ov-ends"
                    className="field"
                    type="datetime-local"
                    value={ovEnds}
                    onChange={(e) => setOvEnds(e.target.value)}
                    required
                  />
                </div>
              </div>
              <div>
                <label className="field-label" htmlFor="ov-reason">
                  Reason (optional)
                </label>
                <input
                  id="ov-reason"
                  className="field"
                  value={ovReason}
                  onChange={(e) => setOvReason(e.target.value)}
                />
              </div>
              <button type="submit" className="btn-primary" disabled={overrideMutation.isPending}>
                {overrideMutation.isPending ? 'Creating…' : 'Create override'}
              </button>
            </form>
          </div>
        </>
      ) : null}
    </div>
  );
}
