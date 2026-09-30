import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  createUptimeCheck,
  fetchServersList,
  fetchUptimeCheck,
  updateUptimeCheck,
} from '../api/client';
import type { UptimeCheckWriteBody } from '../api/types';
import { ApiError } from '../api/errors';

type CheckType = 'http' | 'tcp';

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
  const [type, setType] = useState<CheckType>('http');
  const [enabled, setEnabled] = useState(true);
  const [url, setUrl] = useState('');
  const [expectedStatus, setExpectedStatus] = useState(200);
  const [host, setHost] = useState('');
  const [port, setPort] = useState(443);
  const [serverId, setServerId] = useState<number | ''>('');
  const [intervalSeconds, setIntervalSeconds] = useState(60);
  const [timeoutSeconds, setTimeoutSeconds] = useState(10);
  const [failureThreshold, setFailureThreshold] = useState(3);
  const [recoveryThreshold, setRecoveryThreshold] = useState(1);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const check = detailQuery.data?.check;
    if (!check) return;
    setName(check.name);
    setType(check.type);
    setEnabled(check.enabled);
    setUrl(check.url ?? '');
    setExpectedStatus(check.expected_status ?? 200);
    setHost(check.host ?? '');
    setPort(check.port ?? 443);
    setServerId(check.server_id ?? check.server?.id ?? '');
    setIntervalSeconds(check.interval_seconds);
    setTimeoutSeconds(check.timeout_seconds);
    setFailureThreshold(check.failure_threshold ?? 3);
    setRecoveryThreshold(check.recovery_threshold ?? 1);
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
      server_id: serverId === '' ? null : Number(serverId),
      interval_seconds: intervalSeconds,
      timeout_seconds: timeoutSeconds,
      failure_threshold: failureThreshold,
      recovery_threshold: recoveryThreshold,
    };
    if (type === 'http') {
      body.url = url.trim();
      body.expected_status = expectedStatus;
      body.host = null;
      body.port = null;
    } else {
      body.host = host.trim();
      body.port = port;
      body.url = null;
      body.expected_status = null;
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
          <p className="mt-1 text-sm text-slate-500">HTTP or TCP probe for this workspace</p>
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
              onChange={(e) => setType(e.target.value as CheckType)}
            >
              <option value="http">HTTP</option>
              <option value="tcp">TCP</option>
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
          </>
        ) : (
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
        )}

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
