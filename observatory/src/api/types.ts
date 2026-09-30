export type MetricRange = '1h' | '6h' | '24h' | '7d' | '30d';

export interface AuthUser {
  id: number;
  name: string;
  email: string;
}

export interface MeResponse {
  user: AuthUser;
  plan: string;
  features: {
    metrics: boolean;
    api_tokens: boolean;
    docker_monitoring?: boolean;
    sso?: boolean;
    teams?: boolean;
  };
  auth: {
    two_factor_enabled: boolean;
    token_name: string | null;
    abilities: string[];
    can_read_metrics: boolean;
    sso_2fa_required?: boolean;
  };
  links: {
    dashboard: string;
    api_tokens: string;
    observatory?: string | null;
    two_factor?: string | null;
  };
}

export interface TeamSsoConnectionPayload {
  id: number;
  name: string;
  provider: string;
  issuer: string;
  client_id: string;
  has_client_secret: boolean;
  allowed_email_domains: string[];
  enabled: boolean;
  enforce_sso: boolean;
  enforce_2fa: boolean;
  jit_provisioning: boolean;
  default_role: string;
  scopes: string[] | null;
  last_tested_at: string | null;
}

export interface TeamSsoListItem {
  id: number;
  name: string;
  slug: string;
  plan: string;
  can_sso: boolean;
  sso: TeamSsoConnectionPayload | null;
}

export interface TeamSsoIndexResponse {
  teams: TeamSsoListItem[];
  callback_url: string;
}

export interface TeamSsoShowResponse {
  team: {
    id: number;
    name: string;
    slug: string;
    plan: string;
    can_sso: boolean;
  };
  connection: TeamSsoConnectionPayload | null;
  callback_url: string;
  providers: string[];
}

export interface SsoStartResponse {
  authorization_url: string;
  provider: string;
  team: string | null;
}

export interface MetricPoint {
  ts: string;
  cpu: number;
  cpu_iowait?: number | null;
  cpu_steal?: number | null;
  ram_pct: number;
  swap_pct?: number | null;
  disk_pct: number;
  net_rx_kbps?: number | null;
  net_tx_kbps?: number | null;
  disk_read_kbps?: number | null;
  disk_write_kbps?: number | null;
  load?: string | null;
  samples?: number;
}

export interface TimeseriesResponse {
  server_id: number;
  range: MetricRange;
  resolution: 'raw' | 'hour' | 'day';
  from: string;
  to: string;
  points: MetricPoint[];
}

export interface OverviewServer {
  id: number;
  public_id: string;
  name: string;
  host: string;
  port: number;
  group?: { id: number; name: string } | null;
  latest: {
    recorded_at: string;
    cpu: number;
    ram_pct: number;
    disk_pct: number;
    load?: string | null;
  } | null;
  sparkline: MetricPoint[];
}

export interface OverviewResponse {
  metrics_enabled: boolean;
  plan: string;
  groups?: { id: number; name: string }[];
  servers: OverviewServer[];
}

export type UptimeBucketStatus = 'up' | 'down' | 'unknown';

export interface UptimeBucketSeries {
  since: string;
  bucket_minutes: number;
  buckets: UptimeBucketStatus[] | (number | null)[];
}

export interface UptimeCheckSummary {
  id: number;
  name: string;
  type: 'http' | 'tcp';
  enabled: boolean;
  target: string;
  interval_seconds: number;
  server: { id: number; name: string; host: string; port: number } | null;
  latest: {
    status: string;
    latency_ms: number | null;
    http_status: number | null;
    checked_at: string;
  } | null;
  open_incident: { started_at: string } | null;
}

export interface UptimeCheckWriteBody {
  name: string;
  type: 'http' | 'tcp';
  enabled?: boolean;
  server_id?: number | null;
  url?: string | null;
  expected_status?: number | null;
  host?: string | null;
  port?: number | null;
  interval_seconds?: number;
  timeout_seconds?: number;
  failure_threshold?: number;
  recovery_threshold?: number;
}

export interface UptimeListResponse {
  checks: UptimeCheckSummary[];
}

export interface UptimeDetailResponse {
  check: UptimeCheckSummary & {
    url: string | null;
    host: string | null;
    port: number | null;
    expected_status: number | null;
    timeout_seconds: number;
    failure_threshold?: number;
    recovery_threshold?: number;
    server_id?: number | null;
    project: { id: number; name: string } | null;
    open_incident: { started_at: string; last_error_message: string | null } | null;
  };
  history_24h: UptimeBucketSeries & { buckets: UptimeBucketStatus[] };
  latency_24h: UptimeBucketSeries & { buckets: (number | null)[] };
  recent_results: {
    status: string;
    latency_ms: number | null;
    http_status: number | null;
    error_message: string | null;
    checked_at: string;
  }[];
}

export interface AlertDeliverySettings {
  alert_email: string | null;
  infra_email_enabled: boolean;
  infra_email_digest_minutes: number;
  unreachable_alert_cooldown_minutes: number;
  alert_channel_email: boolean;
  alert_channel_slack: boolean;
  alert_channel_discord: boolean;
  has_slack_webhook: boolean;
  has_discord_webhook: boolean;
  alert_slack_webhook: string | null;
  alert_discord_webhook: string | null;
}

export interface AlertDeliveryResponse {
  delivery: AlertDeliverySettings;
  status?: string;
}

export interface OnCallMember {
  id: number;
  name: string;
  email: string;
}

export interface OnCallSettings {
  enabled: boolean;
  primary_user_id: number | null;
  backup_user_id: number | null;
  timezone: string;
  escalation_minutes: number;
  notify_channels: Array<'email' | 'slack' | 'discord'>;
}

export interface OnCallResponse {
  on_call: OnCallSettings | null;
  members: OnCallMember[];
  requires_team?: boolean;
  message?: string;
  status?: string;
}

export interface ServerListItem {
  id: number;
  name: string;
  host: string;
  port: number;
}

export interface ServersListResponse {
  data: ServerListItem[];
}

export interface MonitoringAlert {
  id: number;
  type: string;
  title: string;
  body: string | null;
  link: string | null;
  read_at: string | null;
  created_at: string;
}

export interface RecentAlertsResponse {
  alerts: MonitoringAlert[];
}

export interface UptimeIncident {
  id: number;
  status: 'open' | 'resolved';
  started_at: string | null;
  resolved_at: string | null;
  duration_seconds: number | null;
  last_error_message: string | null;
  last_latency_ms: number | null;
  last_http_status: number | null;
  check: {
    id: number;
    name: string;
    type: string;
    target: string;
    server: { id: number; name: string } | null;
  } | null;
}

export interface UptimeIncidentsResponse {
  incidents: UptimeIncident[];
}

export interface RuntimeTopProcess {
  pid?: number;
  comm?: string;
  cpu?: number;
  mem?: number;
}

export interface RuntimeDockerItem {
  id?: string | null;
  name?: string | null;
  image?: string | null;
  status?: string | null;
  state?: string | null;
  ports?: string | null;
}

export interface RuntimeDockerStat {
  name?: string | null;
  cpu?: string | null;
  mem?: string | null;
  mem_usage?: string | null;
}

export interface RuntimePm2Item {
  id?: number | null;
  name?: string | null;
  status?: string | null;
  mode?: string | null;
  cpu?: number | null;
  memory?: string | null;
  restarts?: number | null;
}

export interface RuntimeSystemdWatch {
  id: number;
  unit: string;
  last_state: string | null;
  is_down: boolean;
  live_state?: string | null;
  healthy?: boolean;
}

export interface ServerRuntimeResponse {
  server_id: number;
  docker_monitoring: boolean;
  live: boolean;
  skipped_live: boolean;
  skip_reason: string | null;
  host: {
    recorded_at: string | null;
    top_processes: RuntimeTopProcess[];
    failed_services: string[];
  };
  systemd_watches: RuntimeSystemdWatch[];
  docker: {
    installed: boolean;
    items: RuntimeDockerItem[];
    stats: RuntimeDockerStat[];
  };
  pm2: {
    installed: boolean;
    items: RuntimePm2Item[];
  };
}

export type ChartAnnotationKind = 'deploy' | 'alert';

export interface ChartAnnotation {
  id: string;
  kind: ChartAnnotationKind;
  ts: string;
  label: string;
  status: string;
  detail: string | null;
}

export interface AnnotationsResponse {
  server_id: number;
  range: MetricRange;
  from: string;
  to: string;
  annotations: ChartAnnotation[];
}

export interface RuntimeLogsResponse {
  ok: boolean;
  logs: string;
  message?: string;
  docker?: boolean;
  pm2?: boolean;
  container?: string;
  process?: string;
}

export interface FilesystemMount {
  fs: string | null;
  mount: string | null;
  size_gb: number | null;
  used_gb: number | null;
  avail_gb: number | null;
  use_percent: number | null;
}

export interface FilesystemsResponse {
  server_id: number;
  recorded_at: string | null;
  filesystems: FilesystemMount[];
}

export type DashboardKind = 'overview' | 'server' | 'compare';

export interface DashboardConfig {
  path?: string;
  range?: MetricRange;
  refresh_sec?: number;
  server_id?: number;
  server_public_id?: string;
  left_id?: number;
  right_id?: number;
  left_public_id?: string;
  right_public_id?: string;
  prefer_last?: boolean;
}

export interface ObservatoryDashboard {
  id: number | string;
  name: string;
  kind: DashboardKind;
  config: DashboardConfig;
  pinned: boolean;
  builtin: boolean;
  updated_at: string | null;
}

export interface DashboardsResponse {
  presets: ObservatoryDashboard[];
  dashboards: ObservatoryDashboard[];
}
