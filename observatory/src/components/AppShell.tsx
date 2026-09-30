import { NavLink, Outlet } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { ToolbarProvider } from '../context/ToolbarContext';
import { TopBar } from './TopBar';

const navItems = [
  {
    to: '/',
    end: true,
    label: 'Overview',
    icon: 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
  },
  {
    to: '/dashboards',
    end: false,
    label: 'Dashboards',
    icon: 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z',
  },
  {
    to: '/servers',
    end: false,
    label: 'Servers',
    icon: 'M5.25 14.25h13.5m-13.5 0a3 3 0 01-3-3m3 3a3 3 0 100 6h13.5a3 3 0 100-6m-16.5-3a3 3 0 013-3h13.5a3 3 0 013 3m-19.5 0a4.5 4.5 0 01.9-2.7L5.737 5.1a3.375 3.375 0 012.7-1.35h7.126c1.062 0 2.062.5 2.7 1.35l2.587 3.45a4.5 4.5 0 01.9 2.7m0 0a3 3 0 01-3 3m0 3h.008v.008h-.008V18zm15-6a3 3 0 00-3-3H9a3 3 0 00-3 3v8.25',
  },
  {
    to: '/compare',
    end: false,
    label: 'Compare',
    icon: 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
  },
  {
    to: '/uptime',
    end: false,
    label: 'Uptime',
    icon: 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
  },
  {
    to: '/account',
    end: false,
    label: 'Account',
    icon: 'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z',
  },
  {
    to: '/settings/sso',
    end: false,
    label: 'SSO',
    icon: 'M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z',
    ssoOnly: true,
  },
] as const;

function NavIcon({ d }: { d: string }) {
  return (
    <svg className="h-4 w-4 shrink-0" fill="none" stroke="currentColor" strokeWidth="1.5" viewBox="0 0 24 24">
      <path strokeLinecap="round" strokeLinejoin="round" d={d} />
    </svg>
  );
}

export function AppShell() {
  const { plan, logout, features, session, links } = useAuth();
  const planLabel = plan ?? 'free';
  const showSso = Boolean(features?.sso);

  return (
    <div className="flex h-full min-h-screen">
      <aside className="relative flex h-full w-56 shrink-0 flex-col overflow-y-auto border-r border-slate-800/60 bg-slate-900/70">
        <div className="pointer-events-none absolute inset-0 blue-sprinkle opacity-40" aria-hidden="true" />
        <div className="relative flex items-center gap-2.5 border-b border-slate-800/60 px-4 py-4">
          <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 ring-1 ring-sky-500/25">
            <svg className="h-4 w-4 text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="1.8">
              <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5"
              />
            </svg>
          </div>
          <div>
            <span className="text-sm font-semibold tracking-tight text-slate-100">Observatory</span>
            <p className="m-0 text-[10px] text-slate-500">StackPilot monitoring</p>
          </div>
        </div>

        <nav className="relative flex flex-1 flex-col gap-0.5 px-3 py-4">
          {navItems
            .filter((item) => !('ssoOnly' in item && item.ssoOnly) || showSso)
            .map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.end}
              className={({ isActive }) =>
                `group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors no-underline hover:no-underline ${
                  isActive
                    ? 'bg-sky-500/10 text-sky-200 ring-1 ring-inset ring-sky-500/20'
                    : 'text-slate-400 hover:bg-slate-800 hover:text-slate-100'
                }`
              }
            >
              {({ isActive }) => (
                <>
                  <span className={isActive ? 'text-sky-400' : 'text-slate-500 group-hover:text-slate-300'}>
                    <NavIcon d={item.icon} />
                  </span>
                  <span className="flex-1">{item.label}</span>
                </>
              )}
            </NavLink>
          ))}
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
        <div className="relative flex min-w-0 flex-1 flex-col overflow-hidden">
          <div className="pointer-events-none absolute inset-0 blue-sprinkle opacity-20" aria-hidden="true" />
          <TopBar />
          <main className="dashboard-canvas relative flex-1 overflow-y-auto px-4 py-6 lg:px-8 lg:py-8">
            <Outlet />
          </main>
        </div>
      </ToolbarProvider>
    </div>
  );
}
