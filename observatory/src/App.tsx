import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { AppShell } from './components/AppShell';
import { AuthProvider, useAuth } from './context/AuthContext';
import { DensityProvider } from './context/DensityContext';
import { AccountPage } from './pages/AccountPage';
import { AlertDeliveryPage } from './pages/AlertDeliveryPage';
import { AlertMutePage } from './pages/AlertMutePage';
import { AlertSoundSettingsPage } from './pages/AlertSoundSettingsPage';
import { ComparePage } from './pages/ComparePage';
import { DashboardsPage } from './pages/DashboardsPage';
import { DiskGrowthPage } from './pages/DiskGrowthPage';
import { HandoffPage } from './pages/HandoffPage';
import { LoginPage } from './pages/LoginPage';
import { OnCallPage } from './pages/OnCallPage';
import { OverviewPage } from './pages/OverviewPage';
import { ServerMetricsPage } from './pages/ServerMetricsPage';
import { ServersPage } from './pages/ServersPage';
import { SsoSettingsPage } from './pages/SsoSettingsPage';
import { StatusPageDetailPage } from './pages/StatusPageDetailPage';
import { StatusPagesPage } from './pages/StatusPagesPage';
import { UptimeCheckFormPage } from './pages/UptimeCheckFormPage';
import { UptimeDetailPage } from './pages/UptimeDetailPage';
import { UptimeIncidentsPage } from './pages/UptimeIncidentsPage';
import { UptimeListPage } from './pages/UptimeListPage';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 10_000,
      retry: 1,
    },
  },
});

function Protected({ children }: { children: ReactNode }) {
  const { user, loading } = useAuth();
  const location = useLocation();

  if (loading) {
    return (
      <div className="hero-atmosphere flex min-h-full items-center justify-center">
        <p className="text-sm text-slate-400">Checking session…</p>
      </div>
    );
  }
  if (!user) {
    return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  }

  return children;
}

export default function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <DensityProvider>
        <AuthProvider>
          <BrowserRouter>
            <Routes>
              <Route path="/login" element={<LoginPage />} />
              <Route path="/auth/handoff" element={<HandoffPage />} />
              <Route
                element={
                  <Protected>
                    <AppShell />
                  </Protected>
                }
              >
                <Route index element={<OverviewPage />} />
                <Route path="dashboards" element={<DashboardsPage />} />
                <Route path="servers" element={<ServersPage />} />
                <Route path="servers/:serverId" element={<ServerMetricsPage />} />
                <Route path="disk-growth" element={<DiskGrowthPage />} />
                <Route path="compare" element={<ComparePage />} />
                <Route path="uptime" element={<UptimeListPage />} />
                <Route path="uptime/new" element={<UptimeCheckFormPage />} />
                <Route path="uptime/incidents" element={<UptimeIncidentsPage />} />
                <Route path="uptime/:checkId/edit" element={<UptimeCheckFormPage />} />
                <Route path="uptime/:checkId" element={<UptimeDetailPage />} />
                <Route path="status-pages" element={<StatusPagesPage />} />
                <Route path="status-pages/:pageId" element={<StatusPageDetailPage />} />
                <Route path="account" element={<AccountPage />} />
                <Route path="settings/alerts" element={<AlertDeliveryPage />} />
                <Route path="settings/mutes" element={<AlertMutePage />} />
                <Route path="settings/sounds" element={<AlertSoundSettingsPage />} />
                <Route path="settings/on-call" element={<OnCallPage />} />
                <Route path="settings/sso" element={<SsoSettingsPage />} />
              </Route>
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </BrowserRouter>
        </AuthProvider>
      </DensityProvider>
    </QueryClientProvider>
  );
}
