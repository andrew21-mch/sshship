import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { createDashboard, fetchOverview } from '../api/client';
import { defaultNameForKind, inferDashboardFromLocation } from '../lib/dashboards';

/** Compact control to pin the current Observatory view as a saved layout. */
export function SaveLayoutButton() {
  const location = useLocation();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [name, setName] = useState('');
  const [error, setError] = useState<string | null>(null);

  const overview = useQuery({ queryKey: ['overview'], queryFn: fetchOverview, staleTime: 60_000 });

  const current = useMemo(
    () => inferDashboardFromLocation(location.pathname, location.search),
    [location.pathname, location.search],
  );

  const suggested = current
    ? defaultNameForKind(
        current.kind,
        current.kind === 'server' && current.config.server_id
          ? overview.data?.servers.find((s) => s.id === current.config.server_id)?.name
          : undefined,
      )
    : '';

  const save = useMutation({
    mutationFn: createDashboard,
    onSuccess: async () => {
      setOpen(false);
      setName('');
      setError(null);
      await qc.invalidateQueries({ queryKey: ['dashboards'] });
    },
    onError: (err: Error) => setError(err.message),
  });

  if (!current) return null;

  if (!open) {
    return (
      <button
        type="button"
        className="rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-500 transition-colors hover:bg-[#15171a] hover:text-sky-300"
        onClick={() => {
          setName(suggested);
          setOpen(true);
        }}
        title="Save current layout"
      >
        Save layout
      </button>
    );
  }

  return (
    <form
      className="flex flex-wrap items-center gap-1.5"
      onSubmit={(e) => {
        e.preventDefault();
        const n = (name.trim() || suggested).slice(0, 120);
        if (!n) {
          setError('Name required');
          return;
        }
        save.mutate({ name: n, kind: current.kind, config: current.config });
      }}
    >
      <input
        className="field !w-36 !py-1 !text-xs"
        value={name}
        onChange={(e) => setName(e.target.value)}
        placeholder={suggested}
        autoFocus
        maxLength={120}
      />
      <button type="submit" className="btn-secondary-sm" disabled={save.isPending}>
        Save
      </button>
      <button type="button" className="btn-secondary-sm" onClick={() => setOpen(false)}>
        Cancel
      </button>
      {error ? <span className="text-[10px] text-red-400">{error}</span> : null}
    </form>
  );
}
