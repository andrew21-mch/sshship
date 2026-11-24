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
    alerts?: boolean;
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
  provider?: string | null;
  provider_label?: string | null;
  provider_source?: string | null;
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

export type UptimeCheckType = 'http' | 'tcp' | 'heartbeat';
export type UptimeKeywordMode = 'contains' | 'absent';
export type UptimeVantage = 'auto' | 'control_plane' | 'server' | 'dual';
export type AlertSeverity = 'info' | 'warning' | 'critical';
export type OnCallChannel = 'email' | 'slack' | 'discord' | 'pagerduty' | 'opsgenie' | 'webhook' | 'sms' | 'whatsapp' | 'telegram' | 'push';
export type AlertMuteScope = 'all' | 'uptime' | 'infra' | 'project_health';
export type StatusPageIncidentStatus = 'investigating' | 'identified' | 'monitoring' | 'resolved';
export type StatusPageIncidentImpact = 'none' | 'minor' | 'major' | 'critical';

export interface UptimeCheckSummary {
  id: number;
  name: string;
  type: UptimeCheckType;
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
  type: UptimeCheckType;
  enabled?: boolean;
  server_id?: number | null;
  url?: string | null;
  expected_status?: number | null;
  keyword?: string | null;
  keyword_mode?: UptimeKeywordMode | null;
  check_ssl?: boolean;
  ssl_warn_days?: number;
  vantage?: UptimeVantage;
  host?: string | null;
  port?: number | null;
  interval_seconds?: number;
  timeout_seconds?: number;
  failure_threshold?: number;
  recovery_threshold?: number;
  heartbeat_grace_seconds?: number | null;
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
    keyword?: string | null;
    keyword_mode?: UptimeKeywordMode | null;
    check_ssl?: boolean;
    ssl_warn_days?: number;
    vantage?: UptimeVantage;
    heartbeat_token?: string | null;
    heartbeat_url?: string | null;
    heartbeat_grace_seconds?: number | null;
    last_heartbeat_at?: string | null;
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
  alert_channel_pagerduty: boolean;
  alert_channel_opsgenie: boolean;
  alert_channel_webhook: boolean;
  alert_channel_sms: boolean;
  alert_channel_whatsapp: boolean;
  alert_channel_telegram: boolean;
  telegram_connected: boolean;
  telegram_configured: boolean;
  telegram_connect_url: string;
  whatsapp_configured: boolean;
  sms_provider: 'africastalking' | 'twilio' | null;
  alert_channel_push: boolean;
  has_slack_webhook: boolean;
  has_discord_webhook: boolean;
  has_pagerduty_key: boolean;
  has_opsgenie_key: boolean;
  has_outbound_webhook: boolean;
  has_sms_phone: boolean;
  alert_slack_webhook: string | null;
  alert_discord_webhook: string | null;
  alert_pagerduty_routing_key: string | null;
  alert_opsgenie_api_key: string | null;
  alert_opsgenie_responders: string | null;
  alert_outbound_webhook: string | null;
  alert_sms_phone: string | null;
  alert_critical_min_severity: AlertSeverity;
  alert_mute_until: string | null;
  sms_configured: boolean;
  firebase_configured: boolean;
  firebase_web: FirebaseWebConfig | null;
  push_device_count: number;
}

export interface FirebaseWebConfig {
  apiKey: string;
  authDomain: string | null;
  projectId: string;
  messagingSenderId: string;
  appId: string;
  vapidKey: string;
}

export interface AlertDeliveryResponse {
  delivery: AlertDeliverySettings;
  status?: string;
}

export interface AlertMuteWindow {
  id: number;
  team_id: number | null;
  user_id: number | null;
  scope: AlertMuteScope;
  reason: string | null;
  starts_at: string | null;
  ends_at: string | null;
  active: boolean;
}

export interface AlertMutesResponse {
  mute_until: string | null;
  windows: AlertMuteWindow[];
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
  active_rotation_id: number | null;
  timezone: string;
  escalation_minutes: number;
  notify_channels: OnCallChannel[];
  current_user_id?: number | null;
  current_user_name?: string | null;
}

export interface OnCallRotation {
  id: number;
  name: string;
  enabled: boolean;
  timezone: string;
  handoff_weekday: number;
  handoff_time: string;
  rotation_days: number;
  anchor_at: string | null;
  member_user_ids: number[];
  members: Array<{ user_id: number; position: number; name: string | null }>;
}

export interface OnCallOverride {
  id: number;
  user_id: number;
  user_name: string | null;
  starts_at: string | null;
  ends_at: string | null;
  reason: string | null;
  active: boolean;
}

export interface OnCallEscalation {
  id: number;
  source_type: string;
  source_id: number | null;
  title: string;
  body: string | null;
  link: string | null;
  primary_user_id: number | null;
  backup_user_id: number | null;
  escalation_minutes: number;
  primary_notified_at: string | null;
  backup_notified_at: string | null;
  acknowledged_at: string | null;
  acknowledged_by_user_id: number | null;
  created_at: string | null;
}

export interface OnCallResponse {
  on_call: OnCallSettings | null;
  members: OnCallMember[];
  rotations?: OnCallRotation[];
  overrides?: OnCallOverride[];
  open_escalations?: OnCallEscalation[];
  requires_team?: boolean;
  message?: string;
  status?: string;
}

export interface StatusPageSummary {
  id: number;
  name: string;
  slug: string;
  is_public: boolean;
  public_url: string;
  items_count: number;
  subscribers_count: number;
  incidents_count: number;
}

export interface StatusPageItem {
  uptime_check_id: number;
  name: string | null;
  type: string | null;
}

export interface StatusPageSubscriber {
  id: number;
  email: string;
  confirmed: boolean;
  confirmed_at: string | null;
}

export interface StatusPageMaintenance {
  id: number;
  title: string;
  body: string | null;
  starts_at: string | null;
  ends_at: string | null;
  notify_subscribers: boolean;
  active: boolean;
}

export interface StatusPageIncidentUpdate {
  id: number;
  status: StatusPageIncidentStatus;
  body: string;
  created_at: string | null;
}

export interface StatusPageIncident {
  id: number;
  title: string;
  status: StatusPageIncidentStatus;
  impact: StatusPageIncidentImpact;
  resolved_at: string | null;
  created_at: string | null;
  updates: StatusPageIncidentUpdate[];
}

export interface StatusPageDetail extends StatusPageSummary {
  description: string | null;
  access_token: string | null;
  items: StatusPageItem[];
  subscribers: StatusPageSubscriber[];
  maintenances: StatusPageMaintenance[];
  incidents: StatusPageIncident[];
}

export interface StatusPagesListResponse {
  pages: StatusPageSummary[];
}

export interface StatusPageDetailResponse {
  page: StatusPageDetail;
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
  /** Writable layer size (human), from `docker ps -s`. */
  size_rw?: string | null;
  /** Virtual size including image layers (human). */
  size_virtual?: string | null;
  size_rw_bytes?: number | null;
  size_virtual_bytes?: number | null;
}

export interface RuntimeDockerDiskSummary {
  type: string;
  total?: number | null;
  active?: number | null;
  size?: string | null;
  reclaimable?: string | null;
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
    disk_summary?: RuntimeDockerDiskSummary[];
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
  journal?: boolean;
  container?: string;
  process?: string;
  unit?: string;
}

export interface ServerAlertRule {
  id: number;
  kind: string;
  metric: string;
  operator: string;
  threshold: number;
  threshold_value?: number | null;
  threshold_unit?: string | null;
  cooldown_minutes: number;
  window_minutes?: number | null;
  breach_count?: number | null;
  roc_minutes?: number | null;
  roc_threshold?: number | null;
  notify_recovery: boolean;
  notify_email: boolean;
  notify_slack: boolean;
  notify_discord: boolean;
  enabled: boolean;
  label: string;
  last_state?: string | null;
  last_value?: number | null;
  last_alerted_at?: string | null;
  last_evaluated_at?: string | null;
}

export interface ServerSystemdWatchConfig {
  id: number;
  unit: string;
  enabled: boolean;
  is_down: boolean;
  last_state?: string | null;
  last_alerted_at?: string | null;
}

export interface LogAlertRule {
  id: number;
  source: 'docker' | 'systemd' | 'pm2' | string;
  target: string;
  pattern: string;
  window_minutes: number;
  threshold_count: number;
  cooldown_minutes: number;
  notify_email: boolean;
  notify_slack: boolean;
  notify_discord: boolean;
  enabled: boolean;
  last_alerted_at?: string | null;
}

export interface CollectMetricsResponse {
  ok: boolean;
  message?: string;
  cpu?: number;
  ram_pct?: number;
  swap_pct?: number;
  disk_pct?: number;
  load?: string | null;
  recorded_at?: string | null;
}

export interface MonitoringSuggestion {
  id: string;
  group: string;
  title: string;
  description: string;
  recommended?: boolean;
  already_configured?: boolean;
  action?: string;
  payload?: Record<string, unknown>;
  needs_url?: boolean;
  url_options?: { url: string; label: string }[];
  status_page_options?: { id: number; name: string }[];
}

export interface MonitoringSuggestionsResponse {
  ok: boolean;
  message?: string;
  upgrade_required?: boolean;
  discovered?: {
    docker?: { installed: boolean; items: unknown[] };
    pm2?: { installed: boolean; items: unknown[] };
    systemd?: { installed: boolean; items: unknown[] };
  };
  suggestions: MonitoringSuggestion[];
  status?: Record<string, unknown>;
}

export interface MonitoringApplyResponse {
  ok: boolean;
  message?: string;
  applied: { id: string; message: string }[];
  skipped: { id: string; message: string }[];
}

export interface FilesystemMount {
  fs: string | null;
  mount: string | null;
  size_gb: number | null;
  used_gb: number | null;
  avail_gb: number | null;
  use_percent: number | null;
  growth_gb_per_day?: number | null;
  days_until_full?: number | null;
  full_at?: string | null;
  trend?: 'growing' | 'stable' | 'shrinking' | 'insufficient_data' | string | null;
  confidence?: 'low' | 'medium' | 'high' | string | null;
  message?: string | null;
}

export interface DiskGrowthForecast {
  mount: string;
  fs?: string | null;
  used_gb?: number | null;
  size_gb?: number | null;
  avail_gb?: number | null;
  use_percent?: number | null;
  samples?: number;
  span_days?: number;
  growth_gb_per_day?: number | null;
  days_until_full?: number | null;
  full_at?: string | null;
  trend?: string | null;
  confidence?: string | null;
  message?: string | null;
}

export interface FleetDiskGrowthItem extends DiskGrowthForecast {
  server_id: number;
  server_public_id: string | null;
  server_name: string;
}

export interface FleetDiskGrowthResponse {
  lookback_days: number;
  alert_eta_days: number;
  servers_scanned: number;
  at_risk: number;
  items: FleetDiskGrowthItem[];
}

export interface FilesystemsResponse {
  server_id: number;
  recorded_at: string | null;
  filesystems: FilesystemMount[];
  disk_growth?: DiskGrowthForecast[];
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
