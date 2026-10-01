import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { createStatusPage, fetchStatusPages, fetchUptimeChecks } from '../api/client';
import { ApiError } from '../api/errors';

export function StatusPagesPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['status-pages'], queryFn: fetchStatusPages });
  const checksQuery = useQuery({ queryKey: ['uptime'], queryFn: fetchUptimeChecks });

  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [description, setDescription] = useState('');
  const [isPublic, setIsPublic] = useState(true);
  const [checkIds, setCheckIds] = useState<number[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [showForm, setShowForm] = useState(false);

  const createMutation = useMutation({
    mutationFn: createStatusPage,
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['status-pages'] });
      navigate(`/status-pages/${res.page.id}`);
    },
    onError: (err) => {
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const toggleCheck = (id: number) => {
    setCheckIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    createMutation.mutate({
      name: name.trim(),
      slug: slug.trim().toLowerCase(),
      description: description.trim() || null,
      is_public: isPublic,
      uptime_check_ids: checkIds,
    });
  };

  if (query.isLoading) {
    return <p className="text-sm text-slate-400">Loading status pages…</p>;
  }

  const pages = query.data?.pages ?? [];
  const checks = checksQuery.data?.checks ?? [];

  return (
    <div className="page fade-in max-w-2xl space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Status pages</h1>
          <p className="mt-1 text-sm text-slate-500">Public or private pages backed by uptime checks</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <button type="button" className="btn-primary text-xs" onClick={() => setShowForm((v) => !v)}>
            {showForm ? 'Hide form' : 'New page'}
          </button>
          <Link to="/account" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
            ← Account
          </Link>
        </div>
      </div>

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{error}</div>
      ) : null}

      {query.error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
          {(query.error as Error).message}
        </div>
      ) : null}

      {showForm ? (
        <form onSubmit={onSubmit} className="panel space-y-4">
          <div>
            <label className="field-label" htmlFor="sp-name">
              Name
            </label>
            <input
              id="sp-name"
              className="field"
              value={name}
              onChange={(e) => {
                setName(e.target.value);
                if (!slug || slug === name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')) {
                  setSlug(e.target.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''));
                }
              }}
              required
            />
          </div>
          <div>
            <label className="field-label" htmlFor="sp-slug">
              Slug
            </label>
            <input
              id="sp-slug"
              className="field"
              value={slug}
              onChange={(e) => setSlug(e.target.value)}
              required
              pattern="[A-Za-z0-9_-]+"
            />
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
                  <input
                    type="checkbox"
                    checked={checkIds.includes(c.id)}
                    onChange={() => toggleCheck(c.id)}
                  />
                  {c.name}
                </label>
              ))}
            </fieldset>
          ) : null}
          <button type="submit" className="btn-primary" disabled={createMutation.isPending}>
            {createMutation.isPending ? 'Creating…' : 'Create status page'}
          </button>
        </form>
      ) : null}

      <div className="panel space-y-2">
        {pages.length === 0 ? (
          <p className="m-0 text-sm text-slate-500">No status pages yet.</p>
        ) : (
          <ul className="m-0 list-none space-y-2 p-0">
            {pages.map((p) => (
              <li key={p.id}>
                <Link
                  to={`/status-pages/${p.id}`}
                  className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-slate-700/80 px-3 py-2 text-sm text-slate-200 no-underline hover:border-slate-600 hover:bg-slate-900/40"
                >
                  <span>
                    {p.name}
                    <span className="ml-2 text-xs text-slate-500">/{p.slug}</span>
                    {!p.is_public ? <span className="ml-2 text-xs text-amber-400">private</span> : null}
                  </span>
                  <span className="text-xs text-slate-500">
                    {p.items_count} checks · {p.subscribers_count} subs · {p.incidents_count} incidents
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
