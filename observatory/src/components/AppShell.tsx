import { useEffect, useState } from 'react';
import { NavLink, Outlet, useLocation } from 'react-router-dom';
import sshshipMark from '../assets/sshship-mark.svg';
import { useAuth } from '../context/AuthContext';
import { ToolbarProvider } from '../context/ToolbarContext';
import { AlertSoundWatcher } from './AlertSoundWatcher';
import { TopBar } from './TopBar';
import { useMediaQuery } from '../hooks/useMediaQuery';

type NavItem = {
  to: string;
  label: string;
  icon: string;
  /** Exact match only. */
  end?: boolean;
  /** Path prefixes that belong to a sibling item and must not light this one up. */
  exclude?: readonly string[];
  ssoOnly?: boolean;
};

const ICON = {
  overview: 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
  dashboards: 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z',
  servers: 'M5.25 14.25h13.5m-13.5 0a3 3 0 01-3-3m3 3a3 3 0 100 6h13.5a3 3 0 100-6m-16.5-3a3 3 0 013-3h13.5a3 3 0 013 3m-19.5 0a4.5 4.5 0 01.9-2.7L5.737 5.1a3.375 3.375 0 012.7-1.35h7.126c1.062 0 2.062.5 2.7 1.35l2.587 3.45a4.5 4.5 0 01.9 2.7m0 0a3 3 0 01-3 3m0 3h.008v.008h-.008V18zm15-6a3 3 0 00-3-3H9a3 3 0 00-3 3v8.25',
  disk: 'M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941',
  compare: 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
  uptime: 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
  account: 'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z',
  sso: 'M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z',
  incidents: 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z',
  status: 'M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418',
  bell: 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0',
  mute: 'M9.143 17.082a24.248 24.248 0 003.844.148m-3.844-.148a23.856 23.856 0 01-5.455-1.31 8.964 8.964 0 002.3-5.542m3.155 6.852a3 3 0 005.667 1.97m1.965-2.277L21 21m-4.225-4.225a23.81 23.81 0 003.536-1.003A8.967 8.967 0 0118 9.75V9A6 6 0 006.53 6.53m10.245 10.245L6.53 6.53M3 3l3.53 3.53',
  oncall: 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z',
  sound: 'M19.114 5.636a9 9 0 010 12.728M16.463 8.288a5.25 5.25 0 010 7.424M6.75 8.25l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z',
} as const;

const navGroups: { label: string; items: NavItem[] }[] = [
  {
    label: 'Monitor',
    items: [
      { to: '/', end: true, label: 'Overview', icon: ICON.overview },
      { to: '/dashboards', label: 'Dashboards', icon: ICON.dashboards },
      { to: '/servers', label: 'Servers', icon: ICON.servers },
      { to: '/disk-growth', label: 'Disk growth', icon: ICON.disk },
      { to: '/compare', label: 'Compare', icon: ICON.compare },
    ],
  },
  {
    label: 'Uptime',
    items: [
      { to: '/uptime', label: 'Checks', icon: ICON.uptime, exclude: ['/uptime/incidents'] },
      { to: '/uptime/incidents', label: 'Incidents', icon: ICON.incidents },
      { to: '/status-pages', label: 'Status pages', icon: ICON.status },
    ],
  },
  {
    label: 'Alerting',
    items: [
      { to: '/settings/alerts', label: 'Delivery', icon: ICON.bell },
      { to: '/settings/mutes', label: 'Mutes', icon: ICON.mute },
      { to: '/settings/on-call', label: 'On-call', icon: ICON.oncall },
      { to: '/settings/sounds', label: 'Sounds', icon: ICON.sound },
    ],
  },
  {
    label: 'Workspace',
    items: [
      { to: '/account', label: 'Account', icon: ICON.account },
      { to: '/settings/sso', label: 'SSO', icon: ICON.sso, ssoOnly: true },
    ],
  },
];

function NavIcon({ d }: { d: string }) {
  return (
    <svg className="h-4 w-4 shrink-0" fill="none" stroke="currentColor" strokeWidth="1.5" viewBox="0 0 24 24">
      <path strokeLinecap="round" strokeLinejoin="round" d={d} />
    </svg>
  );
}

function isItemActive(item: NavItem, pathname: string): boolean {
  if (item.exclude?.some((p) => pathname === p || pathname.startsWith(`${p}/`))) return false;
  if (item.end) return pathname === item.to;
  return pathname === item.to || pathname.startsWith(`${item.to}/`);
}

export function AppShell() {
  const { plan, logout, features, session, links } = useAuth();
  const planLabel = plan ?? 'free';
  const showSso = Boolean(features?.sso);
  const location = useLocation();
  // The drawer stays open only on the path it was opened from, so navigating closes it.
  const [openedOn, setOpenedOn] = useState<string | null>(null);
  const navOpen = openedOn === location.pathname;
  const setNavOpen = (open: boolean) => setOpenedOn(open ? location.pathname : null);
  const isDesktop = useMediaQuery('(min-width: 1024px)');

  // Escape closes the drawer; lock page scroll while it is open on small screens.
  useEffect(() => {
    if (!navOpen || isDesktop) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpenedOn(null);
    };
    const prev = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    window.addEventListener('keydown', onKey);
    return () => {
      document.body.style.overflow = prev;
      window.removeEventListener('keydown', onKey);
    };
  }, [navOpen, isDesktop]);

  const drawerHidden = !isDesktop && !navOpen;

  return (
    <div className="flex h-dvh min-h-0 overflow-hidden">
      {navOpen && !isDesktop ? (
        <button
          type="button"
          aria-label="Close navigation"
          className="fixed inset-0 z-40 bg-black/60 backdrop-blur-[2px] lg:hidden"
          onClick={() => setNavOpen(false)}
        />
      ) : null}

      <aside
        id="observatory-nav"
        aria-label="Primary"
        inert={drawerHidden || undefined}
        className={`nav-rail fixed inset-y-0 left-0 z-50 flex w-64 max-w-[85vw] shrink-0 flex-col overflow-y-auto border-r border-[#2a2d33] shadow-2xl shadow-black/60 transition-transform duration-200 ease-out lg:static lg:z-auto lg:w-56 lg:translate-x-0 lg:shadow-none ${
          navOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="pointer-events-none absolute inset-0 blue-sprinkle opacity-50" aria-hidden="true" />
        <div className="relative flex items-center gap-2.5 border-b border-[#2a2d33] px-4 py-4">
          <img src={sshshipMark} alt="sshship" className="h-8 w-8 shrink-0 rounded-lg shadow-sm ring-1 ring-emerald-500/20" />
          <div className="min-w-0 flex-1">
            <span className="font-display block text-sm font-semibold tracking-tight text-slate-50">Observatory</span>
            <p className="m-0 text-[10px] tracking-wide text-slate-500">
              sshship<span className="text-emerald-400/80">.cloud</span>
            </p>
          </div>
          <button
            type="button"
            className="rounded-md p-1.5 text-slate-500 hover:bg-slate-800 hover:text-slate-200 lg:hidden"
            onClick={() => setNavOpen(false)}
            aria-label="Close navigation"
          >
            <svg className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.5" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <nav className="relative flex flex-1 flex-col gap-4 px-3 py-4">
          {navGroups.map((group) => {
            const items = group.items.filter((item) => !item.ssoOnly || showSso);
            if (items.length === 0) return null;
            return (
              <div key={group.label} className="flex flex-col gap-0.5">
                <p className="m-0 px-3 pb-1 text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">
                  {group.label}
                </p>
                {items.map((item) => {
                  const isActive = isItemActive(item, location.pathname);
                  return (
                    <NavLink
                      key={item.to}
                      to={item.to}
                      end={item.end}
                      aria-current={isActive ? 'page' : undefined}
                      className={`group flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors no-underline hover:no-underline lg:py-2 ${
                        isActive
                          ? 'bg-sky-500/10 text-sky-200 ring-1 ring-inset ring-sky-500/20'
                          : 'text-slate-400 hover:bg-slate-800 hover:text-slate-100'
                      }`}
                    >
                      <span className={isActive ? 'text-sky-400' : 'text-slate-500 group-hover:text-slate-300'}>
                        <NavIcon d={item.icon} />
                      </span>
                      <span className="flex-1">{item.label}</span>
                    </NavLink>
                  );
                })}
              </div>
            );
          })}
        </nav>
        <div className="relative space-y-0.5 border-t border-slate-800/60 px-3 pb-4 pt-3">
          {session?.sso_2fa_required && links?.two_factor ? (
            <a
              href={links.two_factor}
              target="_blank"
              rel="noopener noreferrer"
              className="mb-2 block rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-[11px] text-amber-200 no-underline hover:no-underline"
            >
              Workspace requires 2FA — enable it →
            </a>
          ) : null}
          <div className="rounded-lg px-3 py-2 text-xs text-slate-500">
            Plan{' '}
            <span className="font-bold uppercase tracking-wider text-sky-400/90">{planLabel}</span>
          </div>
          <button
            type="button"
            onClick={() => void logout()}
            className="group flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm font-medium text-slate-400 transition-colors hover:bg-slate-800 hover:text-red-400"
          >
            <svg
              className="h-4 w-4 shrink-0 text-slate-500 group-hover:text-red-400"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.5"
              viewBox="0 0 24 24"
            >
              <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"
              />
            </svg>
            Sign out
          </button>
        </div>
      </aside>

      <ToolbarProvider>
        <AlertSoundWatcher />
        <div className="relative flex min-w-0 flex-1 flex-col overflow-hidden">
          <div className="pointer-events-none absolute inset-0 blue-sprinkle opacity-20" aria-hidden="true" />
          <TopBar navOpen={navOpen} onToggleNav={() => setNavOpen(!navOpen)} />
          <main className="dashboard-canvas relative flex-1 overflow-x-hidden overflow-y-auto overscroll-contain px-3 py-4 sm:px-4 sm:py-6 lg:px-8 lg:py-8">
            <Outlet />
          </main>
        </div>
      </ToolbarProvider>
    </div>
  );
}
