import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { applyMonitoringSuggestions, fetchMonitoringSuggestions } from '../api/client';
import type { MonitoringSuggestion } from '../api/types';
import { useAuth } from '../context/AuthContext';
import { DashboardPanel } from './DashboardPanel';
import { EmptyState } from './EmptyState';

interface Props {
  serverRef: string;
  /** When true, show as empty-state CTA even before first scan. */
  forceShow?: boolean;
}

export function MonitoringSetupWizard({ serverRef, forceShow = false }: Props) {
  const { session } = useAuth();
  const queryClient = useQueryClient();
  const canManage =
    (session?.abilities ?? []).includes('*') || (session?.abilities ?? []).includes('admin');
  const [scanned, setScanned] = useState(false);
  const [selected, setSelected] = useState<Record<string, boolean>>({});
  const [urls, setUrls] = useState<Record<string, string>>({});
  const [statusPages, setStatusPages] = useState<Record<string, string>>({});
  const [statusMsg, setStatusMsg] = useState<string | null>(null);

  const suggestions = useQuery({
    queryKey: ['monitoring-suggestions', serverRef],
    queryFn: () => fetchMonitoringSuggestions(serverRef),
    enabled: Boolean(serverRef) && canManage && scanned,
    staleTime: 30_000,
  });

  const items = suggestions.data?.suggestions ?? [];
  const pending = useMemo(
    () => items.filter((s) => !s.already_configured),
    [items],
  );

  const applyMut = useMutation({
    mutationFn: async () => {
      const ids = Object.entries(selected)
        .filter(([, on]) => on)
        .map(([id]) => id);
      const payloads: Record<string, Record<string, unknown>> = {};
      for (const id of ids) {
        const payload: Record<string, unknown> = {};
        if (urls[id]) payload.url = urls[id];
        if (statusPages[id]) payload.status_page_id = Number(statusPages[id]);
        if (Object.keys(payload).length) payloads[id] = payload;
      }
      return applyMonitoringSuggestions(serverRef, ids, payloads);
    },
    onSuccess: async (res) => {
      const applied = res.applied?.length ?? 0;
      const skipped = res.skipped?.length ?? 0;
      setStatusMsg(`Applied ${applied}${skipped ? `, skipped ${skipped}` : ''}.`);
      setSelected({});
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['monitoring-suggestions', serverRef] }),
        queryClient.invalidateQueries({ queryKey: ['alert-rules', serverRef] }),
        queryClient.invalidateQueries({ queryKey: ['systemd-watches', serverRef] }),
        queryClient.invalidateQueries({ queryKey: ['log-alerts', serverRef] }),
        queryClient.invalidateQueries({ queryKey: ['runtime', serverRef] }),
      ]);
      await suggestions.refetch();
    },
    onError: (e) => setStatusMsg((e as Error).message || 'Apply failed'),
  });

  if (!canManage && !forceShow) return null;

  const selectedCount = Object.values(selected).filter(Boolean).length;

  return (
    <DashboardPanel
      id="setup"
      title="Monitoring setup"
      subtitle="Scan the host, pick watches, apply"
      accent="neutral"
      menu={false}
      actions={
        canManage ? (
          <button
            type="button"
            className="btn-secondary-sm"
            disabled={suggestions.isFetching}
            onClick={() => {
              setStatusMsg(null);
              if (!scanned) {
                setScanned(true);
                return;
              }
              void suggestions.refetch();
            }}
          >
            {suggestions.isFetching ? 'Scanning…' : scanned ? 'Rescan' : 'Scan'}
          </button>
        ) : null
      }
    >
      {!canManage ? (
        <EmptyState
          title="Admin required"
          description="Sign in with an admin Observatory token to scan and apply suggestions."
        />
      ) : !scanned ? (
        <EmptyState
          accent="sky"
          title="Scan this host"
          description="Discover Docker containers, PM2 apps, systemd units, and host critical alert defaults."
          action={
            <button
              type="button"
              className="btn-primary-sm"
              onClick={() => {
                setStatusMsg(null);
                setScanned(true);
              }}
            >
              Scan now
            </button>
          }
        />
      ) : suggestions.isError ? (
        <p className="m-0 text-sm text-red-300">{(suggestions.error as Error).message}</p>
      ) : suggestions.isLoading ? (
        <p className="m-0 px-1 py-3 text-center text-xs text-slate-600">Scanning…</p>
      ) : pending.length === 0 ? (
        <p className="m-0 px-1 py-3 text-center text-xs text-slate-500">
          Nothing left to configure — watches and rules look set.
        </p>
      ) : (
        <div className="space-y-2">
          {pending.map((s) => (
            <SuggestionRow
              key={s.id}
              suggestion={s}
              checked={Boolean(selected[s.id])}
              url={urls[s.id] ?? ''}
              statusPageId={statusPages[s.id] ?? ''}
              onToggle={(on) => setSelected((prev) => ({ ...prev, [s.id]: on }))}
              onUrl={(v) => setUrls((prev) => ({ ...prev, [s.id]: v }))}
              onStatusPage={(v) => setStatusPages((prev) => ({ ...prev, [s.id]: v }))}
            />
          ))}
          <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
            <p className="m-0 text-[11px] text-slate-500">
              {statusMsg ?? `${selectedCount} selected`}
            </p>
            <button
              type="button"
              className="btn-primary-sm"
              disabled={selectedCount === 0 || applyMut.isPending}
              onClick={() => applyMut.mutate()}
            >
              {applyMut.isPending ? 'Applying…' : 'Apply selected'}
            </button>
          </div>
        </div>
      )}
    </DashboardPanel>
  );
}

function SuggestionRow({
  suggestion,
  checked,
  url,
  statusPageId,
  onToggle,
  onUrl,
  onStatusPage,
}: {
  suggestion: MonitoringSuggestion;
  checked: boolean;
  url: string;
  statusPageId: string;
  onToggle: (on: boolean) => void;
  onUrl: (v: string) => void;
  onStatusPage: (v: string) => void;
}) {
  const needsUrl = Boolean(suggestion.needs_url || suggestion.url_options?.length);
  const pages = suggestion.status_page_options ?? [];

  return (
    <label className="flex gap-2 rounded border border-slate-800/80 bg-slate-950/30 px-2.5 py-2 text-xs">
      <input
        type="checkbox"
        className="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-sky-500"
        checked={checked}
        onChange={(e) => onToggle(e.target.checked)}
      />
      <span className="min-w-0 flex-1 space-y-1.5">
        <span className="block font-medium text-slate-200">
          {suggestion.title}
          {suggestion.recommended ? (
            <span className="ml-1.5 text-[10px] font-normal uppercase tracking-wide text-sky-400/80">
              recommended
            </span>
          ) : null}
        </span>
        <span className="block text-[11px] text-slate-500">{suggestion.description}</span>
        {needsUrl && checked ? (
          <span className="block space-y-1">
            {suggestion.url_options && suggestion.url_options.length > 0 ? (
              <select
                className="w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200"
                value={url}
                onChange={(e) => onUrl(e.target.value)}
              >
                <option value="">Pick URL…</option>
                {suggestion.url_options.map((o) => (
                  <option key={o.url} value={o.url}>
                    {o.label || o.url}
                  </option>
                ))}
                <option value="__custom">Custom URL…</option>
              </select>
            ) : null}
            {(!suggestion.url_options?.length || url === '__custom' || (url && !suggestion.url_options.some((o) => o.url === url))) ? (
              <input
                type="url"
                placeholder="https://…"
                className="w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200"
                value={url === '__custom' ? '' : url}
                onChange={(e) => onUrl(e.target.value)}
                onClick={(e) => e.stopPropagation()}
              />
            ) : null}
            {pages.length > 0 ? (
              <select
                className="w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200"
                value={statusPageId}
                onChange={(e) => onStatusPage(e.target.value)}
              >
                <option value="">Status page (optional)</option>
                {pages.map((p) => (
                  <option key={p.id} value={String(p.id)}>
                    {p.name}
                  </option>
                ))}
              </select>
            ) : null}
          </span>
        ) : null}
      </span>
    </label>
  );
}
