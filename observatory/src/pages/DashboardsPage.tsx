import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { createDashboard, deleteDashboard, fetchDashboards, fetchOverview } from '../api/client';
import type { ObservatoryDashboard } from '../api/types';
import { DashboardPanel } from '../components/DashboardPanel';
import { defaultNameForKind, inferDashboardFromLocation, pathForDashboard } from '../lib/dashboards';

function DashRow({
  dash,
  onOpen,
  onDelete,
  deleting,
}: {
  dash: ObservatoryDashboard;
  onOpen: () => void;
  onDelete?: () => void;
  deleting?: boolean;
}) {
  return (
    <li className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-[#2a2d33] bg-[#0b0c0e]/60 px-3 py-2">
      <div className="min-w-0">
        <button type="button" className="m-0 truncate text-left text-sm font-medium text-slate-200 hover:text-sky-300" onClick={onOpen}>
          {dash.name}
        </button>
        <p className="m-0 mt-0.5 font-mono text-[10px] uppercase tracking-wide text-slate-600">
          {dash.kind}
          {dash.builtin ? ' · preset' : ''}
          {dash.pinned ? ' · pinned' : ''}
        </p>
      </div>
      <div className="flex items-center gap-2">
        <button type="button" className="btn-secondary-sm" onClick={onOpen}>
          Open
        </button>
        {onDelete ? (
          <button type="button" className="btn-secondary-sm text-red-400 hover:text-red-300" disabled={deleting} onClick={onDelete}>
            Delete
          </button>
        ) : null}
      </div>
    </li>
  );
}

export function DashboardsPage() {
  const navigate = useNavigate();
  const location = useLocation();
  const qc = useQueryClient();
  const [saveName, setSaveName] = useState('');
  const [saveError, setSaveError] = useState<string | null>(null);

  const list = useQuery({ queryKey: ['dashboards'], queryFn: fetchDashboards });
  const overview = useQuery({ queryKey: ['overview'], queryFn: fetchOverview });
  const firstServerId = overview.data?.servers[0]?.id ?? null;

  const current = useMemo(
    () => inferDashboardFromLocation(location.pathname, location.search),
    [location.pathname, location.search],
  );

  const save = useMutation({
    mutationFn: createDashboard,
    onSuccess: async () => {
      setSaveName('');
      setSaveError(null);
      await qc.invalidateQueries({ queryKey: ['dashboards'] });
    },
    onError: (err: Error) => setSaveError(err.message),
  });

  const remove = useMutation({
    mutationFn: (id: number) => deleteDashboard(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['dashboards'] });
    },
  });

  const openDash = (dash: ObservatoryDashboard) => {
    navigate(pathForDashboard(dash, firstServerId));
  };

  const suggestedName = current
    ? defaultNameForKind(
        current.kind,
        current.kind === 'server' && current.config.server_id
          ? overview.data?.servers.find((s) => s.id === current.config.server_id)?.name
          : undefined,
      )
    : '';

  return (
    <div className="page fade-in max-w-3xl">
      <div>
        <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Dashboards</h1>
        <p className="mt-1 text-sm text-slate-500">Presets and saved layouts — jump back to a view in one click.</p>
      </div>

      <DashboardPanel title="Built-in presets" subtitle="Always available" accent="cpu">
        {list.isLoading ? (
          <p className="m-0 text-sm text-slate-500">Loading…</p>
        ) : (
          <ul className="m-0 list-none space-y-2 p-0">
            {(list.data?.presets ?? []).map((d) => (
              <DashRow key={String(d.id)} dash={d} onOpen={() => openDash(d)} />
            ))}
          </ul>
        )}
      </DashboardPanel>

      <DashboardPanel title="Saved layouts" subtitle="Synced to your account" accent="ram">
        {(list.data?.dashboards ?? []).length === 0 ? (
          <p className="m-0 text-sm text-slate-500">No saved dashboards yet. Open a view and save it below.</p>
        ) : (
          <ul className="m-0 list-none space-y-2 p-0">
            {(list.data?.dashboards ?? []).map((d) => (
              <DashRow
                key={String(d.id)}
                dash={d}
                onOpen={() => openDash(d)}
                onDelete={typeof d.id === 'number' ? () => remove.mutate(d.id as number) : undefined}
                deleting={remove.isPending}
              />
            ))}
          </ul>
        )}
      </DashboardPanel>

      <DashboardPanel title="Save current view" subtitle={current ? current.kind : 'Navigate to overview, a server, or compare first'} accent="io">
        {!current ? (
          <p className="m-0 text-sm text-slate-500">
            Go to <Link to="/">Overview</Link>, a server, or <Link to="/compare">Compare</Link>, then return here to save.
          </p>
        ) : (
          <form
            className="flex flex-col gap-3 sm:flex-row sm:items-end"
            onSubmit={(e) => {
              e.preventDefault();
              const name = (saveName.trim() || suggestedName).slice(0, 120);
              if (!name) {
                setSaveError('Name is required');
                return;
              }
              save.mutate({
                name,
                kind: current.kind,
                config: current.config,
                pinned: false,
              });
            }}
          >
            <div className="min-w-0 flex-1">
              <label className="field-label" htmlFor="dash-name">
                Name
              </label>
              <input
                id="dash-name"
                className="field"
                value={saveName}
                placeholder={suggestedName}
                onChange={(e) => setSaveName(e.target.value)}
                maxLength={120}
              />
            </div>
            <button type="submit" className="btn-primary" disabled={save.isPending}>
              {save.isPending ? 'Saving…' : 'Save layout'}
            </button>
          </form>
        )}
        {saveError ? <p className="m-0 mt-2 text-sm text-red-300">{saveError}</p> : null}
        {save.isSuccess ? <p className="m-0 mt-2 text-sm text-emerald-400">Saved.</p> : null}
      </DashboardPanel>
    </div>
  );
}
