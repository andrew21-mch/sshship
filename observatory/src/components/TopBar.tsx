import { useQuery } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { fetchOverview } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { useDensity } from '../context/DensityContext';
import { useToolbarSlot } from '../context/ToolbarContext';
import { SaveLayoutButton } from './SaveLayoutButton';
import { AlertSoundToggle } from './AlertSoundWatcher';

function planBadgeClass(plan: string | null | undefined): string {
  switch (plan) {
    case 'starter':
      return 'text-blue-300 border-blue-700';
    case 'pro':
      return 'text-emerald-300 border-emerald-700';
    case 'business':
      return 'text-purple-300 border-purple-700';
    default:
      return 'text-slate-400 border-[#2a2d33]';
  }
}

export function TopBar() {
  const location = useLocation();
  const { user, plan, logout } = useAuth();
  const { density, toggleDensity } = useDensity();
  const toolbar = useToolbarSlot();

  const serverMatch = /^\/servers\/([^/]+)/.exec(location.pathname);
  const serverRef = serverMatch?.[1] ?? null;

  const overview = useQuery({
    queryKey: ['overview'],
    queryFn: fetchOverview,
    enabled: serverRef != null,
  });

  const server = serverRef
    ? overview.data?.servers.find((s) => s.public_id === serverRef || String(s.id) === serverRef)
    : null;

  let breadcrumb: ReactNode;
  if (location.pathname === '/') {
    breadcrumb = (
      <>
        <span className="text-slate-600">Observatory</span>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">Overview</span>
      </>
    );
  } else if (location.pathname === '/servers') {
    breadcrumb = (
      <>
        <span className="text-slate-600">Observatory</span>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">Servers</span>
      </>
    );
  } else if (location.pathname === '/disk-growth') {
    breadcrumb = (
      <>
        <span className="text-slate-600">Observatory</span>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">Disk growth</span>
      </>
    );
  } else if (location.pathname === '/uptime') {
    breadcrumb = (
      <>
        <span className="text-slate-600">Observatory</span>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">Uptime</span>
      </>
    );
  } else if (location.pathname === '/uptime/incidents') {
    breadcrumb = (
      <>
        <Link to="/uptime" className="text-slate-600 transition-colors no-underline hover:text-slate-300 hover:no-underline">
          Uptime
        </Link>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">Incidents</span>
      </>
    );
  } else if (/^\/uptime\/\d+/.test(location.pathname)) {
    const id = location.pathname.split('/')[2];
    breadcrumb = (
      <>
        <Link to="/uptime" className="text-slate-600 transition-colors no-underline hover:text-slate-300 hover:no-underline">
          Uptime
        </Link>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">Check #{id}</span>
      </>
    );
  } else if (location.pathname === '/compare') {
    breadcrumb = (
      <>
        <span className="text-slate-600">Observatory</span>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">Compare</span>
      </>
    );
  } else if (location.pathname === '/dashboards') {
    breadcrumb = (
      <>
        <span className="text-slate-600">Observatory</span>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">Dashboards</span>
      </>
    );
  } else if (location.pathname === '/account') {
    breadcrumb = (
      <>
        <span className="text-slate-600">Observatory</span>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">Account</span>
      </>
    );
  } else if (serverRef) {
    breadcrumb = (
      <>
        <Link to="/" className="text-slate-600 transition-colors no-underline hover:text-slate-300 hover:no-underline">
          Overview
        </Link>
        <span className="text-slate-700">/</span>
        <span className="font-medium text-slate-200">{server?.name ?? 'Server'}</span>
      </>
    );
  } else {
    breadcrumb = <span className="font-medium text-slate-200">Observatory</span>;
  }

  const planLabel = plan ?? 'free';

  return (
    <header className="relative flex min-h-14 shrink-0 flex-wrap items-center justify-between gap-3 border-b border-[#2a2d33] bg-[#111214]/60 px-4 backdrop-blur-sm lg:px-8">
      <div className="relative flex min-w-0 items-center gap-2 text-sm text-slate-400">{breadcrumb}</div>
      <div className="relative flex flex-wrap items-center justify-end gap-3">
        {toolbar ? <div className="flex flex-wrap items-center gap-2">{toolbar}</div> : null}
        <AlertSoundToggle />
        <SaveLayoutButton />
        <button
          type="button"
          className="rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-500 transition-colors hover:bg-[#15171a] hover:text-sky-300"
          onClick={toggleDensity}
          title={density === 'compact' ? 'Switch to comfortable density' : 'Switch to compact density'}
        >
          {density === 'compact' ? 'Comfortable' : 'Compact'}
        </button>
        <div className="flex items-center gap-2 border-l border-[#2a2d33] pl-3">
          <span className="hidden text-sm text-slate-300 sm:block">{user?.name}</span>
          <span
            className={`hidden items-center rounded border px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider sm:inline-flex ${planBadgeClass(planLabel)}`}
          >
            {planLabel.charAt(0).toUpperCase() + planLabel.slice(1)}
          </span>
          <button
            type="button"
            onClick={() => void logout()}
            className="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs text-slate-500 transition-colors hover:bg-[#15171a] hover:text-red-400"
          >
            Logout
          </button>
        </div>
      </div>
    </header>
  );
}
