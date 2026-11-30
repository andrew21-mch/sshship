import { useQuery } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { fetchOverview } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { useDensity } from '../context/DensityContext';
import { useToolbarSlot } from '../context/ToolbarContext';
import { useMediaQuery } from '../hooks/useMediaQuery';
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

const SIMPLE_CRUMBS: Record<string, string> = {
  '/': 'Overview',
  '/servers': 'Servers',
  '/disk-growth': 'Disk growth',
  '/uptime': 'Uptime',
  '/compare': 'Compare',
  '/dashboards': 'Dashboards',
  '/account': 'Account',
  '/status-pages': 'Status pages',
  '/settings/alerts': 'Alert delivery',
  '/settings/mutes': 'Mutes',
  '/settings/on-call': 'On-call',
  '/settings/sounds': 'Alert sounds',
  '/settings/sso': 'SSO',
};

interface TopBarProps {
  navOpen: boolean;
  onToggleNav: () => void;
}

export function TopBar({ navOpen, onToggleNav }: TopBarProps) {
  const location = useLocation();
  const { user, plan, logout } = useAuth();
  const { density, toggleDensity } = useDensity();
  const toolbar = useToolbarSlot();
  const wide = useMediaQuery('(min-width: 1280px)');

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
  const simple = SIMPLE_CRUMBS[location.pathname];
  if (simple) {
    breadcrumb = (
      <>
        <span className="hidden text-slate-600 sm:inline">Observatory</span>
        <span className="hidden text-slate-700 sm:inline">/</span>
        <span className="truncate font-medium text-slate-200">{simple}</span>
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
  } else if (/^\/uptime\/\d+$/.test(location.pathname)) {
    const id = location.pathname.split('/')[2];
    breadcrumb = (
      <>
        <Link to="/uptime" className="text-slate-600 transition-colors no-underline hover:text-slate-300 hover:no-underline">
          Uptime
        </Link>
        <span className="text-slate-700">/</span>
        <span className="truncate font-medium text-slate-200">Check #{id}</span>
      </>
    );
  } else if (/^\/status-pages\/[^/]+/.test(location.pathname)) {
    breadcrumb = (
      <>
        <Link to="/status-pages" className="text-slate-600 transition-colors no-underline hover:text-slate-300 hover:no-underline">
          Status pages
        </Link>
        <span className="text-slate-700">/</span>
        <span className="truncate font-medium text-slate-200">Edit</span>
      </>
    );
  } else if (/^\/uptime\/(new|\d+\/edit)$/.test(location.pathname)) {
    breadcrumb = (
      <>
        <Link to="/uptime" className="text-slate-600 transition-colors no-underline hover:text-slate-300 hover:no-underline">
          Uptime
        </Link>
        <span className="text-slate-700">/</span>
        <span className="truncate font-medium text-slate-200">
          {location.pathname.endsWith('/new') ? 'New check' : 'Edit check'}
        </span>
      </>
    );
  } else if (serverRef) {
    breadcrumb = (
      <>
        <Link to="/" className="text-slate-600 transition-colors no-underline hover:text-slate-300 hover:no-underline">
          Overview
        </Link>
        <span className="text-slate-700">/</span>
        <span className="truncate font-medium text-slate-200">{server?.name ?? 'Server'}</span>
      </>
    );
  } else {
    breadcrumb = <span className="font-medium text-slate-200">Observatory</span>;
  }

  const planLabel = plan ?? 'free';

  const menuButton = (
    <button
      type="button"
      className="-ml-1 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-400 transition-colors hover:bg-[#15171a] hover:text-slate-100 lg:hidden"
      onClick={onToggleNav}
      aria-label={navOpen ? 'Close navigation' : 'Open navigation'}
      aria-expanded={navOpen}
      aria-controls="observatory-nav"
    >
      <svg className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.5" viewBox="0 0 24 24">
        <path strokeLinecap="round" strokeLinejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
      </svg>
    </button>
  );

  return (
    <header className="relative z-30 shrink-0 border-b border-[#2a2d33] bg-[#111214]/80 backdrop-blur-sm">
      <div className="flex min-h-14 items-center justify-between gap-2 px-3 sm:gap-3 sm:px-4 lg:px-8">
        <div className="relative flex min-w-0 flex-1 items-center gap-2 text-sm text-slate-400">
          {menuButton}
          <div className="flex min-w-0 items-center gap-2 whitespace-nowrap">{breadcrumb}</div>
        </div>
        <div className="relative flex shrink-0 items-center justify-end gap-1.5 sm:gap-3">
          {toolbar && wide ? <div className="flex flex-wrap items-center justify-end gap-2">{toolbar}</div> : null}
          <AlertSoundToggle />
          <div className="hidden sm:block">
            <SaveLayoutButton />
          </div>
          <button
            type="button"
            className="hidden rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-500 transition-colors hover:bg-[#15171a] hover:text-sky-300 md:inline-flex"
            onClick={toggleDensity}
            title={density === 'compact' ? 'Switch to comfortable density' : 'Switch to compact density'}
          >
            {density === 'compact' ? 'Comfortable' : 'Compact'}
          </button>
          <div className="hidden items-center gap-2 border-l border-[#2a2d33] pl-3 lg:flex">
            <span className="max-w-[10rem] truncate text-sm text-slate-300">{user?.name}</span>
            <span
              className={`inline-flex items-center rounded border px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider ${planBadgeClass(planLabel)}`}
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
      </div>
      {toolbar && !wide ? (
        <div className="observatory-scroll overflow-x-auto border-t border-[#2a2d33]/70 px-3 py-2 sm:px-4 lg:px-8">
          <div className="flex w-max min-w-full items-center gap-2">{toolbar}</div>
        </div>
      ) : null}
    </header>
  );
}
