import type { DashboardConfig, DashboardKind, MetricRange, ObservatoryDashboard } from '../api/types';
import { readLastServerRef, serverPath } from './lastServer';

export function pathForDashboard(
  dash: Pick<ObservatoryDashboard, 'kind' | 'config'>,
  fallbackServerRef?: string | number | null,
): string {
  const cfg = dash.config ?? {};
  if (dash.kind === 'overview') return '/';
  if (dash.kind === 'server') {
    const ref =
      cfg.server_public_id ??
      (cfg.prefer_last ? readLastServerRef() : null) ??
      (cfg.server_id != null ? String(cfg.server_id) : null) ??
      (fallbackServerRef != null ? String(fallbackServerRef) : null);
    return ref ? serverPath(ref) : '/servers';
  }
  if (dash.kind === 'compare') {
    const qs = new URLSearchParams();
    if (cfg.left_public_id) qs.set('left', cfg.left_public_id);
    else if (cfg.left_id) qs.set('left', String(cfg.left_id));
    if (cfg.right_public_id) qs.set('right', cfg.right_public_id);
    else if (cfg.right_id) qs.set('right', String(cfg.right_id));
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

  const serverMatch = /^\/servers\/([^/]+)/.exec(pathname);
  if (serverMatch) {
    const ref = serverMatch[1];
    const numeric = Number(ref);
    return {
      kind: 'server',
      config: {
        path: pathname,
        server_public_id: Number.isFinite(numeric) && String(numeric) === ref ? undefined : ref,
        server_id: Number.isFinite(numeric) && String(numeric) === ref ? numeric : undefined,
        range,
        refresh_sec: Number.isFinite(refresh_sec) ? refresh_sec : undefined,
      },
    };
  }

  if (pathname === '/compare') {
    const left = params.get('left');
    const right = params.get('right');
    const leftNum = left ? Number(left) : NaN;
    const rightNum = right ? Number(right) : NaN;
    return {
      kind: 'compare',
      config: {
        path: '/compare',
        left_public_id: left && !(Number.isFinite(leftNum) && String(leftNum) === left) ? left : undefined,
        right_public_id: right && !(Number.isFinite(rightNum) && String(rightNum) === right) ? right : undefined,
        left_id: Number.isFinite(leftNum) && left && String(leftNum) === left ? leftNum : undefined,
        right_id: Number.isFinite(rightNum) && right && String(rightNum) === right ? rightNum : undefined,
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
