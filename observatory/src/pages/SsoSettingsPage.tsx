import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import {
  createTeamSso,
  deleteTeamSso,
  fetchTeamSso,
  fetchTeamSsoIndex,
  testTeamSso,
  updateTeamSso,
  updateTeamSsoPolicy,
} from '../api/client';
import type { TeamSsoConnectionPayload } from '../api/types';
import { useAuth } from '../context/AuthContext';

const PROVIDER_LABELS: Record<string, string> = {
  oidc: 'Generic OIDC',
  okta: 'Okta',
  entra: 'Microsoft Entra ID',
  google_workspace: 'Google Workspace',
};

export function SsoSettingsPage() {
  const { features } = useAuth();
  const [searchParams, setSearchParams] = useSearchParams();
  const queryClient = useQueryClient();
  const listQuery = useQuery({ queryKey: ['teams-sso'], queryFn: fetchTeamSsoIndex });

  const teams = listQuery.data?.teams ?? [];
  const callbackUrl = listQuery.data?.callback_url ?? '';

  const selectedId = useMemo(() => {
    const fromQs = Number(searchParams.get('team') ?? '');
    if (fromQs && teams.some((t) => t.id === fromQs)) return fromQs;
    const withCan = teams.find((t) => t.can_sso);
    return withCan?.id ?? teams[0]?.id ?? null;
  }, [searchParams, teams]);

  useEffect(() => {
    if (selectedId && String(selectedId) !== searchParams.get('team')) {
      setSearchParams({ team: String(selectedId) }, { replace: true });
    }
  }, [selectedId, searchParams, setSearchParams]);

  const detailQuery = useQuery({
    queryKey: ['team-sso', selectedId],
    queryFn: () => fetchTeamSso(selectedId!),
    enabled: selectedId != null,
  });

  const team = detailQuery.data?.team;
  const connection = detailQuery.data?.connection ?? null;
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const invalidate = async () => {
    await queryClient.invalidateQueries({ queryKey: ['teams-sso'] });
    if (selectedId) await queryClient.invalidateQueries({ queryKey: ['team-sso', selectedId] });
  };

  if (listQuery.isLoading) {
    return <p className="text-sm text-slate-400">Loading SSO workspaces…</p>;
  }

  if (!teams.length) {
    return (
      <div className="page fade-in max-w-2xl">
        <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Enterprise SSO</h1>
        <p className="mt-2 text-sm text-slate-400">
          No workspaces you can administer. Create a team on the Business plan in the main dashboard first.
        </p>
        <Link to="/account" className="btn-secondary mt-4 inline-flex">
          Back to account
        </Link>
      </div>
    );
  }

  return (
    <div className="page fade-in max-w-3xl space-y-6">
      <div>
        <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Enterprise SSO</h1>
        <p className="mt-1 text-sm text-slate-400">
          Configure OIDC for a workspace. Members sign in here; Blade is only a thin handoff.
        </p>
      </div>

      <div className="panel space-y-3">
        <label className="field-label" htmlFor="team">
          Workspace
        </label>
        <select
          id="team"
          className="field"
          value={selectedId ?? ''}
          onChange={(e) => setSearchParams({ team: e.target.value })}
        >
          {teams.map((t) => (
            <option key={t.id} value={t.id}>
              {t.name} ({t.slug}) · {t.plan}
              {!t.can_sso ? ' — upgrade for SSO' : ''}
            </option>
          ))}
        </select>
        {callbackUrl ? (
          <p className="m-0 break-all text-[11px] text-slate-500">
            IdP redirect URI: <code className="text-emerald-300/90">{callbackUrl}</code>
          </p>
        ) : null}
      </div>

      {status ? (
        <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">{status}</div>
      ) : null}
      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{error}</div>
      ) : null}

      {team && !team.can_sso ? (
        <div className="panel">
          <p className="m-0 text-sm text-slate-300">SSO requires the Business plan for this workspace.</p>
        </div>
      ) : null}

      {team?.can_sso && selectedId ? (
        <SsoEditor
          teamId={selectedId}
          teamSlug={team.slug}
          connection={connection}
          onMessage={(s, e) => {
            setStatus(s);
            setError(e);
          }}
          onChanged={invalidate}
        />
      ) : null}

      {!features?.sso && teams.every((t) => !t.can_sso) ? (
        <p className="text-xs text-slate-500">SSO is a Business-plan feature. Upgrade a workspace to configure it.</p>
      ) : null}
    </div>
  );
}

function SsoEditor({
  teamId,
  teamSlug,
  connection,
  onMessage,
  onChanged,
}: {
  teamId: number;
  teamSlug: string;
  connection: TeamSsoConnectionPayload | null;
  onMessage: (status: string | null, error: string | null) => void;
  onChanged: () => Promise<void>;
}) {
  const [name, setName] = useState(connection?.name ?? 'Corporate SSO');
  const [provider, setProvider] = useState(connection?.provider ?? 'oidc');
  const [issuer, setIssuer] = useState(connection?.issuer ?? '');
  const [clientId, setClientId] = useState(connection?.client_id ?? '');
  const [clientSecret, setClientSecret] = useState('');
  const [domains, setDomains] = useState((connection?.allowed_email_domains ?? []).join(', '));
  const [defaultRole, setDefaultRole] = useState(connection?.default_role ?? 'developer');
  const [scopes, setScopes] = useState((connection?.scopes ?? []).join(' '));

  const [enabled, setEnabled] = useState(connection?.enabled ?? false);
  const [enforceSso, setEnforceSso] = useState(connection?.enforce_sso ?? false);
  const [enforce2fa, setEnforce2fa] = useState(connection?.enforce_2fa ?? false);
  const [jit, setJit] = useState(connection?.jit_provisioning ?? true);

  useEffect(() => {
    setName(connection?.name ?? 'Corporate SSO');
    setProvider(connection?.provider ?? 'oidc');
    setIssuer(connection?.issuer ?? '');
    setClientId(connection?.client_id ?? '');
    setClientSecret('');
    setDomains((connection?.allowed_email_domains ?? []).join(', '));
    setDefaultRole(connection?.default_role ?? 'developer');
    setScopes((connection?.scopes ?? []).join(' '));
    setEnabled(connection?.enabled ?? false);
    setEnforceSso(connection?.enforce_sso ?? false);
    setEnforce2fa(connection?.enforce_2fa ?? false);
    setJit(connection?.jit_provisioning ?? true);
  }, [connection]);

  const saveMut = useMutation({
    mutationFn: async () => {
      const body = {
        name,
        provider,
        issuer,
        client_id: clientId,
        client_secret: clientSecret || undefined,
        allowed_email_domains: domains,
        default_role: defaultRole,
        scopes: scopes || undefined,
      };
      if (connection) return updateTeamSso(teamId, body);
      return createTeamSso(teamId, body);
    },
    onSuccess: async () => {
      onMessage(connection ? 'SSO settings saved.' : 'SSO connection created. Test, then enable.', null);
      await onChanged();
    },
    onError: (e: Error) => onMessage(null, e.message),
  });

  const policyMut = useMutation({
    mutationFn: () =>
      updateTeamSsoPolicy(teamId, {
        enabled,
        enforce_sso: enforceSso,
        enforce_2fa: enforce2fa,
        jit_provisioning: jit,
      }),
    onSuccess: async () => {
      onMessage('SSO policy updated.', null);
      await onChanged();
    },
    onError: (e: Error) => onMessage(null, e.message),
  });

  const testMut = useMutation({
    mutationFn: () => testTeamSso(teamId),
    onSuccess: async (res) => {
      if (res.ok) {
        onMessage(`Discovery OK · ${(res.probe as { jwks_keys?: number })?.jwks_keys ?? '?'} JWKS key(s)`, null);
      } else {
        onMessage(null, res.error ?? 'Test failed');
      }
      await onChanged();
    },
    onError: (e: Error) => onMessage(null, e.message),
  });

  const deleteMut = useMutation({
    mutationFn: () => deleteTeamSso(teamId),
    onSuccess: async () => {
      onMessage('SSO connection removed.', null);
      await onChanged();
    },
    onError: (e: Error) => onMessage(null, e.message),
  });

  function onSave(e: FormEvent) {
    e.preventDefault();
    saveMut.mutate();
  }

  return (
    <>
      <form className="panel space-y-4" onSubmit={onSave}>
        <p className="panel-title">IdP settings</p>
        <p className="m-0 text-xs text-slate-500">Workspace slug for SSO login: <code className="text-slate-300">{teamSlug}</code></p>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="field-label" htmlFor="sso-name">
              Display name
            </label>
            <input id="sso-name" className="field" value={name} onChange={(e) => setName(e.target.value)} required />
          </div>
          <div>
            <label className="field-label" htmlFor="sso-provider">
              Provider
            </label>
            <select id="sso-provider" className="field" value={provider} onChange={(e) => setProvider(e.target.value)}>
              {Object.entries(PROVIDER_LABELS).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </select>
          </div>
        </div>

        <div>
          <label className="field-label" htmlFor="sso-issuer">
            Issuer URL
          </label>
          <input
            id="sso-issuer"
            className="field font-mono"
            value={issuer}
            onChange={(e) => setIssuer(e.target.value)}
            placeholder="https://login.microsoftonline.com/{tenant}/v2.0"
            required
          />
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="field-label" htmlFor="sso-client-id">
              Client ID
            </label>
            <input id="sso-client-id" className="field font-mono" value={clientId} onChange={(e) => setClientId(e.target.value)} required />
          </div>
          <div>
            <label className="field-label" htmlFor="sso-client-secret">
              Client secret {connection ? <span className="font-normal text-slate-500">(blank = keep)</span> : null}
            </label>
            <input
              id="sso-client-secret"
              className="field font-mono"
              type="password"
              autoComplete="new-password"
              value={clientSecret}
              onChange={(e) => setClientSecret(e.target.value)}
              required={!connection}
            />
          </div>
        </div>

        <div>
          <label className="field-label" htmlFor="sso-domains">
            Allowed email domains
          </label>
          <input
            id="sso-domains"
            className="field"
            value={domains}
            onChange={(e) => setDomains(e.target.value)}
            placeholder="acme.com, acme.co.uk"
            required
          />
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="field-label" htmlFor="sso-role">
              Default role (JIT)
            </label>
            <select id="sso-role" className="field" value={defaultRole} onChange={(e) => setDefaultRole(e.target.value)}>
              <option value="developer">Developer</option>
              <option value="viewer">Viewer</option>
              <option value="admin">Admin</option>
            </select>
          </div>
          <div>
            <label className="field-label" htmlFor="sso-scopes">
              Scopes <span className="font-normal text-slate-500">(optional)</span>
            </label>
            <input id="sso-scopes" className="field font-mono" value={scopes} onChange={(e) => setScopes(e.target.value)} placeholder="openid profile email" />
          </div>
        </div>

        <div className="flex flex-wrap gap-2">
          <button type="submit" className="btn-primary" disabled={saveMut.isPending}>
            {connection ? 'Save settings' : 'Create SSO connection'}
          </button>
          {connection ? (
            <button type="button" className="btn-secondary" disabled={testMut.isPending} onClick={() => testMut.mutate()}>
              Test discovery
            </button>
          ) : null}
        </div>
      </form>

      {connection ? (
        <form
          className="panel space-y-3"
          onSubmit={(e) => {
            e.preventDefault();
            policyMut.mutate();
          }}
        >
          <p className="panel-title">Policy</p>
          <label className="flex cursor-pointer items-start gap-3 text-sm text-slate-200">
            <input type="checkbox" checked={enabled} onChange={(e) => setEnabled(e.target.checked)} className="mt-0.5" />
            <span>
              SSO enabled
              <span className="block text-xs text-slate-500">Members can sign in via IdP on Observatory</span>
            </span>
          </label>
          <label className="flex cursor-pointer items-start gap-3 text-sm text-slate-200">
            <input type="checkbox" checked={enforceSso} onChange={(e) => setEnforceSso(e.target.checked)} className="mt-0.5" />
            <span>
              Require SSO (block password &amp; social)
              <span className="block text-xs text-slate-500">Only for allowlisted email domains</span>
            </span>
          </label>
          <label className="flex cursor-pointer items-start gap-3 text-sm text-slate-200">
            <input type="checkbox" checked={enforce2fa} onChange={(e) => setEnforce2fa(e.target.checked)} className="mt-0.5" />
            <span>
              Require app 2FA after SSO
              <span className="block text-xs text-slate-500">Authenticator still required even if IdP MFA is on</span>
            </span>
          </label>
          <label className="flex cursor-pointer items-start gap-3 text-sm text-slate-200">
            <input type="checkbox" checked={jit} onChange={(e) => setJit(e.target.checked)} className="mt-0.5" />
            <span>
              Just-in-time provisioning
              <span className="block text-xs text-slate-500">Create accounts on first SSO login</span>
            </span>
          </label>
          <button type="submit" className="btn-primary" disabled={policyMut.isPending}>
            Update policy
          </button>
          <button
            type="button"
            className="ml-2 text-xs text-red-400 hover:text-red-300"
            disabled={deleteMut.isPending}
            onClick={() => {
              if (confirm('Remove SSO for this workspace?')) deleteMut.mutate();
            }}
          >
            Remove SSO connection
          </button>
        </form>
      ) : null}
    </>
  );
}
