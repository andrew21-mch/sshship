import type { DashboardConfig, DashboardKind, MetricRange, ObservatoryDashboard } from '../api/types';
import { readLastServerId } from './lastServer';

export function pathForDashboard(
  dash: Pick<ObservatoryDashboard, 'kind' | 'config'>,
  fallbackServerId?: number | null,
): string {
  const cfg = dash.config ?? {};
  if (dash.kind === 'overview') return '/';
  if (dash.kind === 'server') {
    const id = cfg.server_id ?? (cfg.prefer_last ? readLastServerId() : null) ?? fallbackServerId;
    return id ? `/servers/${id}` : '/servers';
  }
  if (dash.kind === 'compare') {
    const qs = new URLSearchParams();
    if (cfg.left_id) qs.set('left', String(cfg.left_id));
    if (cfg.right_id) qs.set('right', String(cfg.right_id));
    if (cfg.range) qs.set('range', cfg.range);
    if (cfg.refresh_sec != null) qs.set('refresh', String(cfg.refresh_sec));
    const q = qs.toString();
    return q ? `/compare?${q}` : '/compare';
  }
  return cfg.path ?? '/';
}

export function inferDashboardFromLocation(
  pathname: string,
  search: string,
): { kind: DashboardKind; config: DashboardConfig } | null {
  const params = new URLSearchParams(search);
  const range = (params.get('range') as MetricRange | null) ?? undefined;
  const refreshRaw = params.get('refresh');
  const refresh_sec = refreshRaw != null && refreshRaw !== '' ? Number(refreshRaw) : undefined;

  if (pathname === '/' || pathname === '') {
    return { kind: 'overview', config: { path: '/' } };
  }

  const serverMatch = /^\/servers\/(\d+)/.exec(pathname);
  if (serverMatch) {
    return {
      kind: 'server',
      config: {
        path: pathname,
        server_id: Number(serverMatch[1]),
        range,
        refresh_sec: Number.isFinite(refresh_sec) ? refresh_sec : undefined,
      },
    };
  }

  if (pathname === '/compare') {
    const left = params.get('left');
    const right = params.get('right');
    return {
      kind: 'compare',
      config: {
        path: '/compare',
        left_id: left ? Number(left) : undefined,
        right_id: right ? Number(right) : undefined,
        range: range ?? '24h',
        refresh_sec: Number.isFinite(refresh_sec) ? refresh_sec : undefined,
      },
    };
  }

  return null;
}

export function defaultNameForKind(kind: DashboardKind, hint?: string): string {
  if (kind === 'overview') return 'All servers';
  if (kind === 'server') return hint ? `${hint}` : 'This VPS';
  if (kind === 'compare') return 'Compare A vs B';
  return 'Dashboard';
}
