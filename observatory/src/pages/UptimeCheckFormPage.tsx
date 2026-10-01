import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  createUptimeCheck,
  fetchServersList,
  fetchUptimeCheck,
  updateUptimeCheck,
} from '../api/client';
import type {
  UptimeCheckType,
  UptimeCheckWriteBody,
  UptimeKeywordMode,
  UptimeVantage,
} from '../api/types';
import { ApiError } from '../api/errors';

export function UptimeCheckFormPage() {
  const { checkId } = useParams();
  const isEdit = Boolean(checkId);
  const id = Number(checkId);
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const detailQuery = useQuery({
    queryKey: ['uptime', id],
    queryFn: () => fetchUptimeCheck(id),
    enabled: isEdit && Number.isFinite(id) && id > 0,
  });

  const serversQuery = useQuery({
    queryKey: ['servers-list'],
    queryFn: fetchServersList,
  });

  const [name, setName] = useState('');
  const [type, setType] = useState<UptimeCheckType>('http');
  const [enabled, setEnabled] = useState(true);
  const [url, setUrl] = useState('');
  const [expectedStatus, setExpectedStatus] = useState(200);
  const [keyword, setKeyword] = useState('');
  const [keywordMode, setKeywordMode] = useState<UptimeKeywordMode>('contains');
  const [checkSsl, setCheckSsl] = useState(false);
  const [sslWarnDays, setSslWarnDays] = useState(14);
  const [vantage, setVantage] = useState<UptimeVantage>('auto');
  const [host, setHost] = useState('');
  const [port, setPort] = useState(443);
  const [serverId, setServerId] = useState<number | ''>('');
  const [intervalSeconds, setIntervalSeconds] = useState(60);
  const [timeoutSeconds, setTimeoutSeconds] = useState(10);
  const [failureThreshold, setFailureThreshold] = useState(3);
  const [recoveryThreshold, setRecoveryThreshold] = useState(1);
  const [heartbeatGrace, setHeartbeatGrace] = useState(120);
  const [heartbeatUrl, setHeartbeatUrl] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const check = detailQuery.data?.check;
    if (!check) return;
    setName(check.name);
    setType(check.type);
    setEnabled(check.enabled);
    setUrl(check.url ?? '');
    setExpectedStatus(check.expected_status ?? 200);
    setKeyword(check.keyword ?? '');
    setKeywordMode(check.keyword_mode ?? 'contains');
    setCheckSsl(Boolean(check.check_ssl));
    setSslWarnDays(check.ssl_warn_days ?? 14);
    setVantage(check.vantage ?? 'auto');
    setHost(check.host ?? '');
    setPort(check.port ?? 443);
    setServerId(check.server_id ?? check.server?.id ?? '');
    setIntervalSeconds(check.interval_seconds);
    setTimeoutSeconds(check.timeout_seconds);
    setFailureThreshold(check.failure_threshold ?? 3);
    setRecoveryThreshold(check.recovery_threshold ?? 1);
    setHeartbeatGrace(check.heartbeat_grace_seconds ?? 120);
    setHeartbeatUrl(check.heartbeat_url ?? null);
  }, [detailQuery.data]);

  const servers = serversQuery.data?.data ?? [];

  const onServerChange = (value: string) => {
    if (!value) {
      setServerId('');
      return;
    }
    const sid = Number(value);
    setServerId(sid);
    const server = servers.find((s) => s.id === sid);
    if (server && type === 'tcp') {
      setHost(server.host);
      setPort(server.port);
    }
  };

  const mutation = useMutation({
    mutationFn: async (body: UptimeCheckWriteBody) => {
      if (isEdit) return updateUptimeCheck(id, body);
      return createUptimeCheck(body);
    },
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['uptime'] });
      navigate(`/uptime/${res.check.id}`);
    },
    onError: (err) => {
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    const body: UptimeCheckWriteBody = {
      name: name.trim(),
      type,
      enabled,
      interval_seconds: intervalSeconds,
      timeout_seconds: timeoutSeconds,
      failure_threshold: failureThreshold,
      recovery_threshold: recoveryThreshold,
    };

    if (type === 'heartbeat') {
      body.server_id = null;
      body.url = null;
      body.host = null;
      body.port = null;
      body.expected_status = null;
      body.keyword = null;
      body.keyword_mode = null;
      body.check_ssl = false;
      body.vantage = 'auto';
      body.heartbeat_grace_seconds = heartbeatGrace;
    } else if (type === 'http') {
      body.server_id = serverId === '' ? null : Number(serverId);
      body.url = url.trim();
      body.expected_status = expectedStatus;
      body.keyword = keyword.trim() || null;
      body.keyword_mode = keyword.trim() ? keywordMode : 'contains';
      body.check_ssl = checkSsl;
      body.ssl_warn_days = sslWarnDays;
      body.vantage = vantage;
      body.host = null;
      body.port = null;
      body.heartbeat_grace_seconds = null;
    } else {
      body.server_id = serverId === '' ? null : Number(serverId);
      body.host = host.trim();
      body.port = port;
      body.url = null;
      body.expected_status = null;
      body.keyword = null;
      body.keyword_mode = null;
      body.check_ssl = false;
      body.vantage = vantage;
      body.heartbeat_grace_seconds = null;
    }

    mutation.mutate(body);
  };

  if (isEdit && detailQuery.isLoading) {
    return <p className="text-sm text-slate-400">Loading check…</p>;
  }

  if (isEdit && detailQuery.error) {
    return (
      <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
        {(detailQuery.error as Error).message}
      </div>
    );
  }

  return (
    <div className="page fade-in max-w-2xl space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">
            {isEdit ? 'Edit check' : 'New uptime check'}
          </h1>
          <p className="mt-1 text-sm text-slate-500">HTTP, TCP, or heartbeat probe for this workspace</p>
        </div>
        <Link to={isEdit ? `/uptime/${id}` : '/uptime'} className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
          Cancel
        </Link>
      </div>

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{error}</div>
      ) : null}

      <form onSubmit={onSubmit} className="panel space-y-4">
        <div>
          <label className="field-label" htmlFor="uptime-name">
            Name
          </label>
          <input
            id="uptime-name"
            className="field"
            value={name}
            onChange={(e) => setName(e.target.value)}
            required
            maxLength={128}
          />
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="field-label" htmlFor="uptime-type">
              Type
            </label>
            <select
              id="uptime-type"
              className="field"
              value={type}
              onChange={(e) => setType(e.target.value as UptimeCheckType)}
            >
              <option value="http">HTTP</option>
              <option value="tcp">TCP</option>
              <option value="heartbeat">Heartbeat</option>
            </select>
          </div>
          <div className="flex items-end pb-1">
            <label className="flex items-center gap-2 text-sm text-slate-300">
              <input type="checkbox" checked={enabled} onChange={(e) => setEnabled(e.target.checked)} />
              Enabled
            </label>
          </div>
        </div>

        {type === 'http' ? (
          <>
            <div>
              <label className="field-label" htmlFor="uptime-url">
                URL
              </label>
              <input
                id="uptime-url"
                className="field"
                type="url"
                placeholder="https://example.com/health"
                value={url}
                onChange={(e) => setUrl(e.target.value)}
                required
              />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label className="field-label" htmlFor="uptime-status">
                  Expected status
                </label>
                <input
                  id="uptime-status"
                  className="field"
                  type="number"
                  min={100}
                  max={599}
                  value={expectedStatus}
                  onChange={(e) => setExpectedStatus(Number(e.target.value))}
                />
              </div>
              <div>
                <label className="field-label" htmlFor="uptime-keyword-mode">
                  Keyword mode
                </label>
                <select
                  id="uptime-keyword-mode"
                  className="field"
                  value={keywordMode}
                  onChange={(e) => setKeywordMode(e.target.value as UptimeKeywordMode)}
                >
                  <option value="contains">Contains</option>
                  <option value="absent">Absent</option>
                </select>
              </div>
            </div>
            <div>
              <label className="field-label" htmlFor="uptime-keyword">
                Keyword (optional)
              </label>
              <input
                id="uptime-keyword"
                className="field"
                value={keyword}
                onChange={(e) => setKeyword(e.target.value)}
                placeholder="ok"
              />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="flex items-end pb-1">
                <label className="flex items-center gap-2 text-sm text-slate-300">
                  <input type="checkbox" checked={checkSsl} onChange={(e) => setCheckSsl(e.target.checked)} />
                  Check SSL expiry
                </label>
              </div>
              <div>
                <label className="field-label" htmlFor="ssl-warn">
                  SSL warn days
                </label>
                <input
                  id="ssl-warn"
                  className="field"
                  type="number"
                  min={1}
                  max={90}
                  value={sslWarnDays}
                  onChange={(e) => setSslWarnDays(Number(e.target.value))}
                  disabled={!checkSsl}
                />
              </div>
            </div>
          </>
        ) : null}

        {type === 'tcp' ? (
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="field-label" htmlFor="uptime-host">
                Host
              </label>
              <input
                id="uptime-host"
                className="field"
                value={host}
                onChange={(e) => setHost(e.target.value)}
                required
              />
            </div>
            <div>
              <label className="field-label" htmlFor="uptime-port">
                Port
              </label>
              <input
                id="uptime-port"
                className="field"
                type="number"
                min={1}
                max={65535}
                value={port}
                onChange={(e) => setPort(Number(e.target.value))}
                required
              />
            </div>
          </div>
        ) : null}

        {type === 'heartbeat' ? (
          <div>
            <label className="field-label" htmlFor="hb-grace">
              Grace period (seconds)
            </label>
            <input
              id="hb-grace"
              className="field"
              type="number"
              min={30}
              max={86400}
              value={heartbeatGrace}
              onChange={(e) => setHeartbeatGrace(Number(e.target.value))}
            />
            {heartbeatUrl ? (
              <p className="m-0 mt-2 break-all font-mono text-xs text-slate-400">
                Ping URL: {heartbeatUrl}
              </p>
            ) : (
              <p className="m-0 mt-2 text-xs text-slate-500">Heartbeat URL is shown after the check is created.</p>
            )}
          </div>
        ) : null}

        {type !== 'heartbeat' ? (
          <>
            <div>
              <label className="field-label" htmlFor="uptime-vantage">
                Vantage
              </label>
              <select
                id="uptime-vantage"
                className="field"
                value={vantage}
                onChange={(e) => setVantage(e.target.value as UptimeVantage)}
              >
                <option value="auto">Auto</option>
                <option value="control_plane">Control plane</option>
                <option value="server">Attached server</option>
                <option value="dual">Dual</option>
              </select>
            </div>

            <div>
              <label className="field-label" htmlFor="uptime-server">
                Attach server (optional)
              </label>
              <select
                id="uptime-server"
                className="field"
                value={serverId === '' ? '' : String(serverId)}
                onChange={(e) => onServerChange(e.target.value)}
              >
                <option value="">None</option>
                {servers.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name} ({s.host}:{s.port})
                  </option>
                ))}
              </select>
            </div>
          </>
        ) : null}

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="field-label" htmlFor="uptime-interval">
              Interval (seconds)
            </label>
            <input
              id="uptime-interval"
              className="field"
              type="number"
              min={30}
              max={3600}
              value={intervalSeconds}
              onChange={(e) => setIntervalSeconds(Number(e.target.value))}
            />
          </div>
          <div>
            <label className="field-label" htmlFor="uptime-timeout">
              Timeout (seconds)
            </label>
            <input
              id="uptime-timeout"
              className="field"
              type="number"
              min={2}
              max={60}
              value={timeoutSeconds}
              onChange={(e) => setTimeoutSeconds(Number(e.target.value))}
            />
          </div>
          <div>
            <label className="field-label" htmlFor="uptime-fail">
              Failure threshold
            </label>
            <input
              id="uptime-fail"
              className="field"
              type="number"
              min={1}
              max={20}
              value={failureThreshold}
              onChange={(e) => setFailureThreshold(Number(e.target.value))}
            />
          </div>
          <div>
            <label className="field-label" htmlFor="uptime-recover">
              Recovery threshold
            </label>
            <input
              id="uptime-recover"
              className="field"
              type="number"
              min={1}
              max={20}
              value={recoveryThreshold}
              onChange={(e) => setRecoveryThreshold(Number(e.target.value))}
            />
          </div>
        </div>

        <div className="flex flex-wrap gap-2 pt-2">
          <button type="submit" className="btn-primary" disabled={mutation.isPending}>
            {mutation.isPending ? 'Saving…' : isEdit ? 'Save changes' : 'Create check'}
          </button>
          <Link to={isEdit ? `/uptime/${id}` : '/uptime'} className="btn-secondary">
            Cancel
          </Link>
        </div>
      </form>
    </div>
  );
}
