import { emitUnauthorized } from './authEvents';
import { ApiError, messageFromPayload } from './errors';
import type {
  AnnotationsResponse,
  AuthUser,
  DashboardsResponse,
  FilesystemsResponse,
  FleetDiskGrowthResponse,
  MeResponse,
  MetricRange,
  ObservatoryDashboard,
  OverviewResponse,
  RecentAlertsResponse,
  RuntimeLogsResponse,
  ServerAlertRule,
  ServerRuntimeResponse,
  ServerSystemdWatchConfig,
  LogAlertRule,
  CollectMetricsResponse,
  MonitoringSuggestionsResponse,
  MonitoringApplyResponse,
  TimeseriesResponse,
  UptimeDetailResponse,
  UptimeIncidentsResponse,
  UptimeListResponse,
  UptimeCheckWriteBody,
  AlertDeliveryResponse,
  AlertMutesResponse,
  AlertMuteWindow,
  OnCallEscalation,
  OnCallOverride,
  OnCallResponse,
  OnCallRotation,
  ServersListResponse,
  StatusPageDetailResponse,
  StatusPagesListResponse,
  StatusPageIncident,
  StatusPageMaintenance,
} from './types';

const TOKEN_KEY = 'observatory_token';

export interface LoginResponse {
  token: string;
  token_type: string;
  user: AuthUser;
}

export interface TwoFactorChallengeResponse {
  two_factor_required: true;
  challenge_token: string;
  message: string;
}

export type LoginResult = LoginResponse | TwoFactorChallengeResponse;

export function isTwoFactorChallenge(data: LoginResult): data is TwoFactorChallengeResponse {
  return 'two_factor_required' in data && data.two_factor_required === true;
}


function apiBase(): string {
  const fromEnv = import.meta.env.VITE_API_BASE_URL?.replace(/\/$/, '');
  return fromEnv ?? '';
}

export function getStoredToken(): string | null {
  return localStorage.getItem(TOKEN_KEY);
}

export function setStoredToken(token: string | null): void {
  if (token) {
    localStorage.setItem(TOKEN_KEY, token);
  } else {
    localStorage.removeItem(TOKEN_KEY);
  }
}

export function hasStoredSession(): boolean {
  return Boolean(getStoredToken());
}

interface RequestOptions {
  skipAuth?: boolean;
}

async function request<T>(path: string, init: RequestInit = {}, options: RequestOptions = {}): Promise<T> {
  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  if (init.body && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json');
  }

  if (!options.skipAuth) {
    const token = getStoredToken();
    if (token) {
      headers.set('Authorization', `Bearer ${token}`);
    }
  }

  const res = await fetch(`${apiBase()}${path}`, { ...init, headers });
  const text = await res.text();
  let json: unknown = null;
  if (text) {
    try {
      json = JSON.parse(text);
    } catch {
      json = { message: text };
    }
  }

  if (!res.ok) {
    const message = messageFromPayload(json, `Request failed (${res.status})`);
    const err = new ApiError(message, res.status, json);
    if (err.isUnauthorized && !options.skipAuth) {
      setStoredToken(null);
      emitUnauthorized();
    }
    throw err;
  }

  return json as T;
}

export async function loginWithPassword(email: string, password: string): Promise<LoginResult> {
  setStoredToken(null);
  const data = await request<LoginResult>(
    '/api/v1/login',
    {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    },
    { skipAuth: true },
  );
  if (isTwoFactorChallenge(data)) {
    return data;
  }
  setStoredToken(data.token);
  return data;
}

export async function loginWithTwoFactor(challengeToken: string, code: string): Promise<LoginResponse> {
  const data = await request<LoginResponse>(
    '/api/v1/login/two-factor',
    {
      method: 'POST',
      body: JSON.stringify({ challenge_token: challengeToken, code }),
    },
    { skipAuth: true },
  );
  setStoredToken(data.token);
  return data;
}

export async function loginWithHandoff(code: string): Promise<LoginResponse> {
  setStoredToken(null);
  const data = await request<LoginResponse>(
    '/api/v1/auth/handoff',
    {
      method: 'POST',
      body: JSON.stringify({ code }),
    },
    { skipAuth: true },
  );
  setStoredToken(data.token);
  return data;
}

export async function startSso(body: {
  email?: string;
  workspace?: string;
  next?: string;
}): Promise<import('./types').SsoStartResponse> {
  return request(
    '/api/v1/sso/start',
    {
      method: 'POST',
      body: JSON.stringify(body),
    },
    { skipAuth: true },
  );
}

export async function fetchTeamSsoIndex(): Promise<import('./types').TeamSsoIndexResponse> {
  return request('/api/v1/teams/sso');
}

export async function fetchTeamSso(teamId: number): Promise<import('./types').TeamSsoShowResponse> {
  return request(`/api/v1/teams/${teamId}/sso`);
}

export async function createTeamSso(
  teamId: number,
  body: Record<string, unknown>,
): Promise<{ connection: import('./types').TeamSsoConnectionPayload }> {
  return request(`/api/v1/teams/${teamId}/sso`, {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function updateTeamSso(
  teamId: number,
  body: Record<string, unknown>,
): Promise<{ connection: import('./types').TeamSsoConnectionPayload }> {
  return request(`/api/v1/teams/${teamId}/sso`, {
    method: 'PUT',
    body: JSON.stringify(body),
  });
}

export async function updateTeamSsoPolicy(
  teamId: number,
  body: {
    enabled: boolean;
    enforce_sso: boolean;
    enforce_2fa: boolean;
    jit_provisioning: boolean;
  },
): Promise<{ connection: import('./types').TeamSsoConnectionPayload }> {
  return request(`/api/v1/teams/${teamId}/sso/policy`, {
    method: 'PUT',
    body: JSON.stringify(body),
  });
}

export async function testTeamSso(
  teamId: number,
): Promise<{ ok: boolean; probe?: Record<string, unknown>; error?: string; connection?: import('./types').TeamSsoConnectionPayload }> {
  return request(`/api/v1/teams/${teamId}/sso/test`, { method: 'POST' });
}

export async function deleteTeamSso(teamId: number): Promise<{ ok: boolean }> {
  return request(`/api/v1/teams/${teamId}/sso`, { method: 'DELETE' });
}

export async function fetchMe(): Promise<MeResponse> {
  return request<MeResponse>('/api/v1/me');
}

export async function fetchOverview(): Promise<OverviewResponse> {
  return request<OverviewResponse>('/api/v1/monitoring/overview');
}

/** Numeric id (legacy) or public_id (preferred). */
export type ServerRef = string | number;

export async function fetchServerMetrics(
  serverRef: ServerRef,
  range: MetricRange,
): Promise<TimeseriesResponse> {
  const qs = new URLSearchParams({ range });
  return request<TimeseriesResponse>(`/api/v1/servers/${serverRef}/metrics?${qs}`);
}

export async function fetchServerRuntime(serverRef: ServerRef): Promise<ServerRuntimeResponse> {
  return request<ServerRuntimeResponse>(`/api/v1/servers/${serverRef}/runtime`);
}

export async function fetchServerAnnotations(
  serverRef: ServerRef,
  range: MetricRange,
): Promise<AnnotationsResponse> {
  const qs = new URLSearchParams({ range });
  return request<AnnotationsResponse>(`/api/v1/servers/${serverRef}/annotations?${qs}`);
}

export type RuntimeLogOpts = {
  lines?: number;
  sinceMinutes?: number;
  filter?: string;
};

export async function fetchDockerLogs(
  serverRef: ServerRef,
  container: string,
  linesOrOpts: number | RuntimeLogOpts = 150,
): Promise<RuntimeLogsResponse> {
  const opts: RuntimeLogOpts = typeof linesOrOpts === 'number' ? { lines: linesOrOpts } : linesOrOpts;
  const qs = new URLSearchParams({ container, lines: String(opts.lines ?? 150) });
  if (opts.sinceMinutes) qs.set('since_minutes', String(opts.sinceMinutes));
  if (opts.filter) qs.set('filter', opts.filter);
  return request<RuntimeLogsResponse>(`/api/v1/servers/${serverRef}/runtime/docker-logs?${qs}`);
}

export async function runDockerAction(
  serverRef: ServerRef,
  action: 'restart' | 'start' | 'stop' | 'rm',
  container: string,
  confirmation: string,
): Promise<{ ok: boolean; action: string; container: string; output?: string; message?: string | null }> {
  return request(`/api/v1/servers/${serverRef}/runtime/docker-action`, {
    method: 'POST',
    body: JSON.stringify({ action, container, confirmation }),
  });
}

export async function fetchPm2Logs(
  serverRef: ServerRef,
  process: string,
  linesOrOpts: number | RuntimeLogOpts = 150,
): Promise<RuntimeLogsResponse> {
  const opts: RuntimeLogOpts = typeof linesOrOpts === 'number' ? { lines: linesOrOpts } : linesOrOpts;
  const qs = new URLSearchParams({ process, lines: String(opts.lines ?? 150) });
  if (opts.filter) qs.set('filter', opts.filter);
  return request<RuntimeLogsResponse>(`/api/v1/servers/${serverRef}/runtime/pm2-logs?${qs}`);
}

export async function fetchJournalLogs(
  serverRef: ServerRef,
  unit: string,
  opts: RuntimeLogOpts = {},
): Promise<RuntimeLogsResponse> {
  const qs = new URLSearchParams({ unit, lines: String(opts.lines ?? 150) });
  if (opts.sinceMinutes) qs.set('since_minutes', String(opts.sinceMinutes));
  if (opts.filter) qs.set('filter', opts.filter);
  return request<RuntimeLogsResponse>(`/api/v1/servers/${serverRef}/runtime/journal-logs?${qs}`);
}

async function downloadRuntimeLogs(path: string, filename: string): Promise<void> {
  const headers = new Headers({ Accept: 'text/plain' });
  const token = getStoredToken();
  if (token) headers.set('Authorization', `Bearer ${token}`);
  const res = await fetch(`${apiBase()}${path}`, { headers });
  if (!res.ok) {
    const text = await res.text();
    let message = `Download failed (${res.status})`;
    try {
      message = messageFromPayload(JSON.parse(text), message);
    } catch {
      if (text) message = text.slice(0, 200);
    }
    if (res.status === 401) {
      setStoredToken(null);
      emitUnauthorized();
    }
    throw new ApiError(message, res.status);
  }
  const blob = await res.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

export async function downloadDockerLogs(
  serverRef: ServerRef,
  container: string,
  opts: RuntimeLogOpts = {},
): Promise<void> {
  const qs = new URLSearchParams({ container, lines: String(opts.lines ?? 500) });
  if (opts.sinceMinutes) qs.set('since_minutes', String(opts.sinceMinutes));
  if (opts.filter) qs.set('filter', opts.filter);
  await downloadRuntimeLogs(
    `/api/v1/servers/${serverRef}/runtime/docker-logs/download?${qs}`,
    `docker-${container}-logs.txt`,
  );
}

export async function downloadPm2Logs(
  serverRef: ServerRef,
  process: string,
  opts: RuntimeLogOpts = {},
): Promise<void> {
  const qs = new URLSearchParams({ process, lines: String(opts.lines ?? 500) });
  if (opts.filter) qs.set('filter', opts.filter);
  await downloadRuntimeLogs(
    `/api/v1/servers/${serverRef}/runtime/pm2-logs/download?${qs}`,
    `pm2-${process}-logs.txt`,
  );
}

export async function downloadJournalLogs(
  serverRef: ServerRef,
  unit: string,
  opts: RuntimeLogOpts = {},
): Promise<void> {
  const qs = new URLSearchParams({ unit, lines: String(opts.lines ?? 500) });
  if (opts.sinceMinutes) qs.set('since_minutes', String(opts.sinceMinutes));
  if (opts.filter) qs.set('filter', opts.filter);
  await downloadRuntimeLogs(
    `/api/v1/servers/${serverRef}/runtime/journal-logs/download?${qs}`,
    `journal-${unit}.txt`,
  );
}

export type LogStreamKind = 'docker' | 'pm2' | 'journal';

/** Live log stream via fetch + SSE (Bearer-compatible). Returns an abort handle. */
export function openRuntimeLogStream(
  serverRef: ServerRef,
  kind: LogStreamKind,
  target: string,
  opts: { lines?: number; onEvent: (event: string, data: string) => void; onError?: (message: string) => void },
): { abort: () => void; done: Promise<void> } {
  const controller = new AbortController();
  const lines = opts.lines ?? 200;
  let path = '';
  if (kind === 'docker') {
    const qs = new URLSearchParams({ container: target, tail: String(lines) });
    path = `/api/v1/servers/${serverRef}/runtime/docker-logs/stream?${qs}`;
  } else if (kind === 'pm2') {
    const qs = new URLSearchParams({ process: target, lines: String(lines) });
    path = `/api/v1/servers/${serverRef}/runtime/pm2-logs/stream?${qs}`;
  } else {
    const qs = new URLSearchParams({ unit: target, lines: String(lines) });
    path = `/api/v1/servers/${serverRef}/runtime/journal-logs/stream?${qs}`;
  }

  const done = (async () => {
    const { consumeSse } = await import('../lib/sse');
    const headers = new Headers({ Accept: 'text/event-stream' });
    const token = getStoredToken();
    if (token) headers.set('Authorization', `Bearer ${token}`);
    const res = await fetch(`${apiBase()}${path}`, { headers, signal: controller.signal });
    if (res.status === 401) {
      setStoredToken(null);
      emitUnauthorized();
      throw new ApiError('Unauthorized', 401);
    }
    await consumeSse(res, { onEvent: opts.onEvent, onError: opts.onError }, controller.signal);
  })();

  return {
    abort: () => controller.abort(),
    done,
  };
}

export async function fetchAlertRules(serverRef: ServerRef): Promise<{ data: ServerAlertRule[] }> {
  return request(`/api/v1/servers/${serverRef}/alert-rules`);
}

export async function createAlertRule(
  serverRef: ServerRef,
  body: Record<string, unknown>,
): Promise<{ data: ServerAlertRule }> {
  return request(`/api/v1/servers/${serverRef}/alert-rules`, {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function toggleAlertRule(
  serverRef: ServerRef,
  ruleId: number,
): Promise<{ data: ServerAlertRule }> {
  return request(`/api/v1/servers/${serverRef}/alert-rules/${ruleId}/toggle`, { method: 'PUT' });
}

export async function deleteAlertRule(serverRef: ServerRef, ruleId: number): Promise<{ ok: boolean }> {
  return request(`/api/v1/servers/${serverRef}/alert-rules/${ruleId}`, { method: 'DELETE' });
}

export async function fetchSystemdWatches(
  serverRef: ServerRef,
): Promise<{ data: ServerSystemdWatchConfig[] }> {
  return request(`/api/v1/servers/${serverRef}/systemd-watches`);
}

export async function createSystemdWatch(
  serverRef: ServerRef,
  unit: string,
): Promise<{ data: ServerSystemdWatchConfig; already_exists?: boolean }> {
  return request(`/api/v1/servers/${serverRef}/systemd-watches`, {
    method: 'POST',
    body: JSON.stringify({ unit }),
  });
}

export async function toggleSystemdWatch(
  serverRef: ServerRef,
  watchId: number,
): Promise<{ data: ServerSystemdWatchConfig }> {
  return request(`/api/v1/servers/${serverRef}/systemd-watches/${watchId}/toggle`, { method: 'PUT' });
}

export async function deleteSystemdWatch(
  serverRef: ServerRef,
  watchId: number,
): Promise<{ ok: boolean }> {
  return request(`/api/v1/servers/${serverRef}/systemd-watches/${watchId}`, { method: 'DELETE' });
}

export async function fetchLogAlerts(serverRef: ServerRef): Promise<{ data: LogAlertRule[] }> {
  return request(`/api/v1/servers/${serverRef}/log-alerts`);
}

export async function createLogAlert(
  serverRef: ServerRef,
  body: Record<string, unknown>,
): Promise<{ data: LogAlertRule }> {
  return request(`/api/v1/servers/${serverRef}/log-alerts`, {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function toggleLogAlert(
  serverRef: ServerRef,
  ruleId: number,
): Promise<{ data: LogAlertRule }> {
  return request(`/api/v1/servers/${serverRef}/log-alerts/${ruleId}/toggle`, { method: 'PUT' });
}

export async function deleteLogAlert(serverRef: ServerRef, ruleId: number): Promise<{ ok: boolean }> {
  return request(`/api/v1/servers/${serverRef}/log-alerts/${ruleId}`, { method: 'DELETE' });
}

export async function collectServerMetrics(serverRef: ServerRef): Promise<CollectMetricsResponse> {
  return request(`/api/v1/servers/${serverRef}/collect-metrics`, { method: 'POST' });
}

export async function fetchMonitoringSuggestions(
  serverRef: ServerRef,
): Promise<MonitoringSuggestionsResponse> {
  return request(`/api/v1/servers/${serverRef}/monitoring/suggestions`);
}

export async function applyMonitoringSuggestions(
  serverRef: ServerRef,
  ids: string[],
  payloads?: Record<string, Record<string, unknown>>,
): Promise<MonitoringApplyResponse> {
  return request(`/api/v1/servers/${serverRef}/monitoring/apply`, {
    method: 'POST',
    body: JSON.stringify({ ids, payloads }),
  });
}

export async function fetchServerFilesystems(serverRef: ServerRef): Promise<FilesystemsResponse> {
  return request<FilesystemsResponse>(`/api/v1/servers/${serverRef}/filesystems`);
}

export async function fetchFleetDiskGrowth(): Promise<FleetDiskGrowthResponse> {
  return request<FleetDiskGrowthResponse>('/api/v1/monitoring/disk-growth');
}

export async function fetchDashboards(): Promise<DashboardsResponse> {
  return request<DashboardsResponse>('/api/v1/observatory/dashboards');
}

export async function createDashboard(body: {
  name: string;
  kind: ObservatoryDashboard['kind'];
  config: ObservatoryDashboard['config'];
  pinned?: boolean;
}): Promise<ObservatoryDashboard> {
  return request<ObservatoryDashboard>('/api/v1/observatory/dashboards', {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function deleteDashboard(id: number): Promise<void> {
  await request<{ ok: boolean }>(`/api/v1/observatory/dashboards/${id}`, { method: 'DELETE' });
}

export async function fetchUptimeChecks(): Promise<UptimeListResponse> {
  return request<UptimeListResponse>('/api/v1/monitoring/uptime');
}

export async function fetchUptimeIncidents(
  status: 'open' | 'resolved' | 'all' = 'all',
  limit = 40,
): Promise<UptimeIncidentsResponse> {
  const qs = new URLSearchParams({ status, limit: String(limit) });
  return request<UptimeIncidentsResponse>(`/api/v1/monitoring/uptime/incidents?${qs}`);
}

export async function fetchUptimeCheck(checkId: number): Promise<UptimeDetailResponse> {
  return request<UptimeDetailResponse>(`/api/v1/monitoring/uptime/${checkId}`);
}

export async function createUptimeCheck(
  body: UptimeCheckWriteBody,
): Promise<{ check: UptimeDetailResponse['check']; status: string }> {
  return request('/api/v1/monitoring/uptime', {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function updateUptimeCheck(
  checkId: number,
  body: UptimeCheckWriteBody,
): Promise<{ check: UptimeDetailResponse['check']; status: string }> {
  return request(`/api/v1/monitoring/uptime/${checkId}`, {
    method: 'PUT',
    body: JSON.stringify(body),
  });
}

export async function deleteUptimeCheck(checkId: number): Promise<{ ok: boolean; status: string }> {
  return request(`/api/v1/monitoring/uptime/${checkId}`, { method: 'DELETE' });
}

export async function fetchServersList(): Promise<ServersListResponse> {
  return request<ServersListResponse>('/api/v1/servers?per_page=100');
}

export async function fetchAlertDelivery(): Promise<AlertDeliveryResponse> {
  return request<AlertDeliveryResponse>('/api/v1/monitoring/alert-delivery');
}

export async function updateAlertDelivery(
  body: Record<string, unknown>,
): Promise<AlertDeliveryResponse> {
  return request('/api/v1/monitoring/alert-delivery', {
    method: 'PUT',
    body: JSON.stringify(body),
  });
}

export async function registerPushDevice(body: {
  token: string;
  platform?: 'web' | 'android' | 'ios';
}): Promise<{ device: { id: number; platform: string }; status: string }> {
  return request('/api/v1/monitoring/push-devices', {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function unregisterPushDeviceByToken(token: string): Promise<{ status: string }> {
  return request('/api/v1/monitoring/push-devices', {
    method: 'DELETE',
    body: JSON.stringify({ token }),
  });
}

export async function fetchOnCall(): Promise<OnCallResponse> {
  return request<OnCallResponse>('/api/v1/monitoring/on-call');
}

export async function updateOnCall(body: Record<string, unknown>): Promise<OnCallResponse> {
  return request('/api/v1/monitoring/on-call', {
    method: 'PUT',
    body: JSON.stringify(body),
  });
}

export async function createOnCallRotation(
  body: Record<string, unknown>,
): Promise<{ rotation: OnCallRotation; status: string }> {
  return request('/api/v1/monitoring/on-call/rotations', {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function updateOnCallRotation(
  rotationId: number,
  body: Record<string, unknown>,
): Promise<{ rotation: OnCallRotation; status: string }> {
  return request(`/api/v1/monitoring/on-call/rotations/${rotationId}`, {
    method: 'PUT',
    body: JSON.stringify(body),
  });
}

export async function deleteOnCallRotation(rotationId: number): Promise<{ status: string }> {
  return request(`/api/v1/monitoring/on-call/rotations/${rotationId}`, { method: 'DELETE' });
}

export async function createOnCallOverride(
  body: Record<string, unknown>,
): Promise<{ override: OnCallOverride; status: string }> {
  return request('/api/v1/monitoring/on-call/overrides', {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function deleteOnCallOverride(overrideId: number): Promise<{ status: string }> {
  return request(`/api/v1/monitoring/on-call/overrides/${overrideId}`, { method: 'DELETE' });
}

export async function acknowledgeOnCallEscalation(
  escalationId: number,
): Promise<{ escalation: OnCallEscalation; status: string }> {
  return request(`/api/v1/monitoring/on-call/escalations/${escalationId}/ack`, { method: 'POST' });
}

export async function fetchAlertMutes(): Promise<AlertMutesResponse> {
  return request<AlertMutesResponse>('/api/v1/monitoring/alert-mutes');
}

export async function createAlertMute(
  body: Record<string, unknown>,
): Promise<{ window: AlertMuteWindow; status: string }> {
  return request('/api/v1/monitoring/alert-mutes', {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function deleteAlertMute(muteId: number): Promise<{ status: string }> {
  return request(`/api/v1/monitoring/alert-mutes/${muteId}`, { method: 'DELETE' });
}

export async function fetchStatusPages(): Promise<StatusPagesListResponse> {
  return request<StatusPagesListResponse>('/api/v1/monitoring/status-pages');
}

export async function fetchStatusPage(pageId: number): Promise<StatusPageDetailResponse> {
  return request<StatusPageDetailResponse>(`/api/v1/monitoring/status-pages/${pageId}`);
}

export async function createStatusPage(
  body: Record<string, unknown>,
): Promise<StatusPageDetailResponse> {
  return request('/api/v1/monitoring/status-pages', {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function updateStatusPage(
  pageId: number,
  body: Record<string, unknown>,
): Promise<StatusPageDetailResponse> {
  return request(`/api/v1/monitoring/status-pages/${pageId}`, {
    method: 'PUT',
    body: JSON.stringify(body),
  });
}

export async function deleteStatusPage(pageId: number): Promise<{ status: string }> {
  return request(`/api/v1/monitoring/status-pages/${pageId}`, { method: 'DELETE' });
}

export async function createStatusPageMaintenance(
  pageId: number,
  body: Record<string, unknown>,
): Promise<{ maintenance: StatusPageMaintenance }> {
  return request(`/api/v1/monitoring/status-pages/${pageId}/maintenances`, {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function deleteStatusPageMaintenance(
  pageId: number,
  maintenanceId: number,
): Promise<{ status: string }> {
  return request(`/api/v1/monitoring/status-pages/${pageId}/maintenances/${maintenanceId}`, {
    method: 'DELETE',
  });
}

export async function createStatusPageIncident(
  pageId: number,
  body: Record<string, unknown>,
): Promise<{ incident: StatusPageIncident }> {
  return request(`/api/v1/monitoring/status-pages/${pageId}/incidents`, {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function createStatusPageIncidentUpdate(
  pageId: number,
  incidentId: number,
  body: Record<string, unknown>,
): Promise<{ incident: StatusPageIncident; update: { id: number; status: string; body: string; created_at: string | null } }> {
  return request(`/api/v1/monitoring/status-pages/${pageId}/incidents/${incidentId}/updates`, {
    method: 'POST',
    body: JSON.stringify(body),
  });
}

export async function deleteStatusPageSubscriber(
  pageId: number,
  subscriberId: number,
): Promise<{ status: string }> {
  return request(`/api/v1/monitoring/status-pages/${pageId}/subscribers/${subscriberId}`, {
    method: 'DELETE',
  });
}

export async function fetchRecentAlerts(limit = 20): Promise<RecentAlertsResponse> {
  const qs = new URLSearchParams({ limit: String(limit) });
  return request<RecentAlertsResponse>(`/api/v1/monitoring/alerts/recent?${qs}`);
}

export async function acknowledgeAlert(alertId: number): Promise<{ ok: boolean; id: number; read_at: string | null }> {
  return request(`/api/v1/monitoring/alerts/${alertId}/ack`, { method: 'POST' });
}

export async function acknowledgeAllAlerts(): Promise<{ ok: boolean; acknowledged: number }> {
  return request('/api/v1/monitoring/alerts/ack-all', { method: 'POST' });
}

export async function logout(): Promise<void> {
  try {
    if (getStoredToken()) {
      await request<{ ok: boolean }>('/api/v1/logout', { method: 'POST' });
    }
  } finally {
    setStoredToken(null);
  }
}
