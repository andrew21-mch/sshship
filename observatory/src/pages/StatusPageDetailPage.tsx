import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  createStatusPageIncident,
  createStatusPageIncidentUpdate,
  createStatusPageMaintenance,
  deleteStatusPage,
  deleteStatusPageMaintenance,
  deleteStatusPageSubscriber,
  fetchStatusPage,
  fetchUptimeChecks,
  updateStatusPage,
} from '../api/client';
import type { StatusPageIncidentImpact, StatusPageIncidentStatus } from '../api/types';
import { ApiError } from '../api/errors';

function fromDatetimeLocal(value: string): string | null {
  if (!value.trim()) return null;
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return null;
  return d.toISOString();
}

export function StatusPageDetailPage() {
  const { pageId } = useParams();
  const id = Number(pageId);
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const query = useQuery({
    queryKey: ['status-page', id],
    queryFn: () => fetchStatusPage(id),
    enabled: Number.isFinite(id) && id > 0,
  });
  const checksQuery = useQuery({ queryKey: ['uptime'], queryFn: fetchUptimeChecks });

  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [description, setDescription] = useState('');
  const [isPublic, setIsPublic] = useState(true);
  const [checkIds, setCheckIds] = useState<number[]>([]);
  const [editHydrated, setEditHydrated] = useState(false);

  const [mntTitle, setMntTitle] = useState('');
  const [mntBody, setMntBody] = useState('');
  const [mntStarts, setMntStarts] = useState('');
  const [mntEnds, setMntEnds] = useState('');

  const [incTitle, setIncTitle] = useState('');
  const [incStatus, setIncStatus] = useState<StatusPageIncidentStatus>('investigating');
  const [incImpact, setIncImpact] = useState<StatusPageIncidentImpact>('minor');
  const [incBody, setIncBody] = useState('');

  const [updateIncidentId, setUpdateIncidentId] = useState<number | ''>('');
  const [updateStatus, setUpdateStatus] = useState<StatusPageIncidentStatus>('monitoring');
  const [updateBody, setUpdateBody] = useState('');

  const page = query.data?.page;
  if (page && !editHydrated) {
    setName(page.name);
    setSlug(page.slug);
    setDescription(page.description ?? '');
    setIsPublic(page.is_public);
    setCheckIds(page.items.map((i) => i.uptime_check_id));
    setEditHydrated(true);
  }

  const invalidate = async () => {
    await queryClient.invalidateQueries({ queryKey: ['status-page', id] });
    await queryClient.invalidateQueries({ queryKey: ['status-pages'] });
  };

  const onErr = (err: unknown) => {
    setStatus(null);
    setError(err instanceof ApiError ? err.message : (err as Error).message);
  };

  const saveMutation = useMutation({
    mutationFn: (body: Record<string, unknown>) => updateStatusPage(id, body),
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Saved.');
      setError(null);
      setEditHydrated(false);
      await invalidate();
    },
    onError: onErr,
  });

  const deleteMutation = useMutation({
    mutationFn: () => deleteStatusPage(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['status-pages'] });
      navigate('/status-pages');
    },
    onError: onErr,
  });

  const mntMutation = useMutation({
    mutationFn: (body: Record<string, unknown>) => createStatusPageMaintenance(id, body),
    onSuccess: async () => {
      setStatus('Maintenance scheduled.');
      setError(null);
      setMntTitle('');
      setMntBody('');
      setMntStarts('');
      setMntEnds('');
      await invalidate();
    },
    onError: onErr,
  });

  const deleteMntMutation = useMutation({
    mutationFn: (mntId: number) => deleteStatusPageMaintenance(id, mntId),
    onSuccess: async () => {
      setStatus('Maintenance removed.');
      setError(null);
      await invalidate();
    },
    onError: onErr,
  });

  const incMutation = useMutation({
    mutationFn: (body: Record<string, unknown>) => createStatusPageIncident(id, body),
    onSuccess: async () => {
      setStatus('Incident posted.');
      setError(null);
      setIncTitle('');
      setIncBody('');
      await invalidate();
    },
    onError: onErr,
  });

  const updateMutation = useMutation({
    mutationFn: ({ incidentId, body }: { incidentId: number; body: Record<string, unknown> }) =>
      createStatusPageIncidentUpdate(id, incidentId, body),
    onSuccess: async () => {
      setStatus('Incident update posted.');
      setError(null);
      setUpdateBody('');
      await invalidate();
    },
    onError: onErr,
  });

  const deleteSubMutation = useMutation({
    mutationFn: (subId: number) => deleteStatusPageSubscriber(id, subId),
    onSuccess: async () => {
      setStatus('Subscriber removed.');
      setError(null);
      await invalidate();
    },
    onError: onErr,
  });

  const toggleCheck = (checkId: number) => {
    setCheckIds((prev) => (prev.includes(checkId) ? prev.filter((x) => x !== checkId) : [...prev, checkId]));
  };

  const onSave = (e: FormEvent) => {
    e.preventDefault();
    saveMutation.mutate({
      name: name.trim(),
      slug: slug.trim().toLowerCase(),
      description: description.trim() || null,
      is_public: isPublic,
      uptime_check_ids: checkIds,
    });
  };

  const onMaintenance = (e: FormEvent) => {
    e.preventDefault();
    const starts = fromDatetimeLocal(mntStarts);
    const ends = fromDatetimeLocal(mntEnds);
    if (!starts || !ends) {
      setError('Maintenance start and end are required.');
      return;
    }
    mntMutation.mutate({
      title: mntTitle.trim(),
      body: mntBody.trim() || null,
      starts_at: starts,
      ends_at: ends,
      notify_subscribers: true,
    });
  };

  const onIncident = (e: FormEvent) => {
    e.preventDefault();
    incMutation.mutate({
      title: incTitle.trim(),
      status: incStatus,
      impact: incImpact,
      body: incBody.trim(),
      notify_subscribers: true,
    });
  };

  const onIncidentUpdate = (e: FormEvent) => {
    e.preventDefault();
    if (updateIncidentId === '') {
      setError('Select an incident to update.');
      return;
    }
    updateMutation.mutate({
      incidentId: Number(updateIncidentId),
      body: {
        status: updateStatus,
        body: updateBody.trim(),
        notify_subscribers: true,
      },
    });
  };

  if (!Number.isFinite(id) || id <= 0) {
    return (
      <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
        Invalid status page id.
      </div>
    );
  }

  if (query.isLoading) {
    return <p className="text-sm text-slate-400">Loading status page…</p>;
  }

  if (query.error) {
    return (
      <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
        {(query.error as Error).message}
      </div>
    );
  }

  const checks = checksQuery.data?.checks ?? [];
  const incidents = page?.incidents ?? [];
  const openIncidents = incidents.filter((i) => i.status !== 'resolved');

  return (
    <div className="page fade-in max-w-2xl space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <Link to="/status-pages" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
            ← Status pages
          </Link>
          <h1 className="font-display m-0 mt-1 text-xl font-semibold text-slate-50">{page?.name ?? `Page #${id}`}</h1>
          {page?.public_url ? (
            <a
              href={page.public_url}
              target="_blank"
              rel="noopener noreferrer"
              className="mt-1 inline-block text-xs text-sky-400 no-underline hover:text-sky-300"
            >
              {page.public_url}
            </a>
          ) : null}
        </div>
        <button
          type="button"
          className="btn-secondary text-xs text-red-300"
          disabled={deleteMutation.isPending}
          onClick={() => {
            if (window.confirm(`Delete status page “${page?.name ?? id}”?`)) {
              deleteMutation.mutate();
            }
          }}
        >
          Delete
        </button>
      </div>

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{error}</div>
      ) : null}
      {status ? (
        <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
          {status}
        </div>
      ) : null}

      {page?.access_token ? (
        <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-100">
          Private access token: <span className="font-mono">{page.access_token}</span>
        </div>
      ) : null}

      <form onSubmit={onSave} className="panel space-y-4">
        <p className="panel-title">Settings</p>
        <div>
          <label className="field-label" htmlFor="sp-name">
            Name
          </label>
          <input id="sp-name" className="field" value={name} onChange={(e) => setName(e.target.value)} required />
        </div>
        <div>
          <label className="field-label" htmlFor="sp-slug">
            Slug
          </label>
          <input id="sp-slug" className="field" value={slug} onChange={(e) => setSlug(e.target.value)} required />
        </div>
        <div>
          <label className="field-label" htmlFor="sp-desc">
            Description
          </label>
          <textarea
            id="sp-desc"
            className="field min-h-[72px]"
            value={description}
            onChange={(e) => setDescription(e.target.value)}
          />
        </div>
        <label className="flex items-center gap-2 text-sm text-slate-300">
          <input type="checkbox" checked={isPublic} onChange={(e) => setIsPublic(e.target.checked)} />
          Public
        </label>
        {checks.length > 0 ? (
          <fieldset className="m-0 space-y-2 border-0 p-0">
            <legend className="field-label mb-1">Uptime checks</legend>
            {checks.map((c) => (
              <label key={c.id} className="flex items-center gap-2 text-sm text-slate-300">
                <input type="checkbox" checked={checkIds.includes(c.id)} onChange={() => toggleCheck(c.id)} />
                {c.name}
              </label>
            ))}
          </fieldset>
        ) : null}
        <button type="submit" className="btn-primary" disabled={saveMutation.isPending}>
          {saveMutation.isPending ? 'Saving…' : 'Save page'}
        </button>
      </form>

      <div className="panel space-y-3">
        <p className="panel-title">Maintenances</p>
        {(page?.maintenances ?? []).length === 0 ? (
          <p className="m-0 text-sm text-slate-500">None scheduled.</p>
        ) : (
          <ul className="m-0 list-none space-y-2 p-0">
            {page!.maintenances.map((m) => (
              <li
                key={m.id}
                className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-slate-700/80 px-3 py-2 text-sm text-slate-300"
              >
                <span>
                  {m.title}
                  {m.active ? <span className="ml-2 text-xs text-emerald-400">active</span> : null}
                  <span className="ml-2 text-xs text-slate-500">
                    {m.starts_at ? new Date(m.starts_at).toLocaleString() : '—'} →{' '}
                    {m.ends_at ? new Date(m.ends_at).toLocaleString() : '—'}
                  </span>
                </span>
                <button
                  type="button"
                  className="btn-secondary text-xs text-red-300"
                  disabled={deleteMntMutation.isPending}
                  onClick={() => deleteMntMutation.mutate(m.id)}
                >
                  Remove
                </button>
              </li>
            ))}
          </ul>
        )}
        <form onSubmit={onMaintenance} className="space-y-3 border-t border-slate-700/60 pt-4">
          <p className="m-0 text-xs font-medium uppercase tracking-wide text-slate-500">Schedule maintenance</p>
          <input
            className="field"
            placeholder="Title"
            value={mntTitle}
            onChange={(e) => setMntTitle(e.target.value)}
            required
          />
          <textarea
            className="field min-h-[56px]"
            placeholder="Body (optional)"
            value={mntBody}
            onChange={(e) => setMntBody(e.target.value)}
          />
          <div className="grid gap-4 sm:grid-cols-2">
            <input
              className="field"
              type="datetime-local"
              value={mntStarts}
              onChange={(e) => setMntStarts(e.target.value)}
              required
            />
            <input
              className="field"
              type="datetime-local"
              value={mntEnds}
              onChange={(e) => setMntEnds(e.target.value)}
              required
            />
          </div>
          <button type="submit" className="btn-primary" disabled={mntMutation.isPending}>
            {mntMutation.isPending ? 'Saving…' : 'Add maintenance'}
          </button>
        </form>
      </div>

      <div className="panel space-y-3">
        <p className="panel-title">Incidents</p>
        {incidents.length === 0 ? (
          <p className="m-0 text-sm text-slate-500">No incidents.</p>
        ) : (
          <ul className="m-0 list-none space-y-3 p-0">
            {incidents.map((inc) => (
              <li key={inc.id} className="rounded-md border border-slate-700/80 px-3 py-2">
                <p className="m-0 text-sm font-medium text-slate-100">
                  {inc.title}{' '}
                  <span className="text-xs font-normal text-slate-500">
                    {inc.status} · {inc.impact}
                  </span>
                </p>
                {inc.updates[0] ? (
                  <p className="m-0 mt-1 text-xs text-slate-500">{inc.updates[0].body}</p>
                ) : null}
              </li>
            ))}
          </ul>
        )}

        <form onSubmit={onIncident} className="space-y-3 border-t border-slate-700/60 pt-4">
          <p className="m-0 text-xs font-medium uppercase tracking-wide text-slate-500">New incident</p>
          <input
            className="field"
            placeholder="Title"
            value={incTitle}
            onChange={(e) => setIncTitle(e.target.value)}
            required
          />
          <div className="grid gap-4 sm:grid-cols-2">
            <select
              className="field"
              value={incStatus}
              onChange={(e) => setIncStatus(e.target.value as StatusPageIncidentStatus)}
            >
              <option value="investigating">Investigating</option>
              <option value="identified">Identified</option>
              <option value="monitoring">Monitoring</option>
              <option value="resolved">Resolved</option>
            </select>
            <select
              className="field"
              value={incImpact}
              onChange={(e) => setIncImpact(e.target.value as StatusPageIncidentImpact)}
            >
              <option value="none">None</option>
              <option value="minor">Minor</option>
              <option value="major">Major</option>
              <option value="critical">Critical</option>
            </select>
          </div>
          <textarea
            className="field min-h-[72px]"
            placeholder="Update body"
            value={incBody}
            onChange={(e) => setIncBody(e.target.value)}
            required
          />
          <button type="submit" className="btn-primary" disabled={incMutation.isPending}>
            {incMutation.isPending ? 'Posting…' : 'Post incident'}
          </button>
        </form>

        {openIncidents.length > 0 ? (
          <form onSubmit={onIncidentUpdate} className="space-y-3 border-t border-slate-700/60 pt-4">
            <p className="m-0 text-xs font-medium uppercase tracking-wide text-slate-500">Add update</p>
            <select
              className="field"
              value={updateIncidentId === '' ? '' : String(updateIncidentId)}
              onChange={(e) => setUpdateIncidentId(e.target.value ? Number(e.target.value) : '')}
              required
            >
              <option value="">Select incident</option>
              {openIncidents.map((i) => (
                <option key={i.id} value={i.id}>
                  {i.title}
                </option>
              ))}
            </select>
            <select
              className="field"
              value={updateStatus}
              onChange={(e) => setUpdateStatus(e.target.value as StatusPageIncidentStatus)}
            >
              <option value="investigating">Investigating</option>
              <option value="identified">Identified</option>
              <option value="monitoring">Monitoring</option>
              <option value="resolved">Resolved</option>
            </select>
            <textarea
              className="field min-h-[56px]"
              value={updateBody}
              onChange={(e) => setUpdateBody(e.target.value)}
              required
            />
            <button type="submit" className="btn-primary" disabled={updateMutation.isPending}>
              {updateMutation.isPending ? 'Posting…' : 'Post update'}
            </button>
          </form>
        ) : null}
      </div>

      <div className="panel space-y-3">
        <p className="panel-title">Subscribers</p>
        {(page?.subscribers ?? []).length === 0 ? (
          <p className="m-0 text-sm text-slate-500">No subscribers.</p>
        ) : (
          <ul className="m-0 list-none space-y-2 p-0">
            {page!.subscribers.map((s) => (
              <li
                key={s.id}
                className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-slate-700/80 px-3 py-2 text-sm text-slate-300"
              >
                <span>
                  {s.email}
                  {s.confirmed ? (
                    <span className="ml-2 text-xs text-emerald-400">confirmed</span>
                  ) : (
                    <span className="ml-2 text-xs text-slate-500">pending</span>
                  )}
                </span>
                <button
                  type="button"
                  className="btn-secondary text-xs text-red-300"
                  disabled={deleteSubMutation.isPending}
                  onClick={() => deleteSubMutation.mutate(s.id)}
                >
                  Remove
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
