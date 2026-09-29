import { useAuth } from '../context/AuthContext';
import { useDensity } from '../context/DensityContext';

export function AccountPage() {
  const { user, plan, metricsEnabled, session, links, logout } = useAuth();
  const { density, setDensity } = useDensity();

  if (!user) {
    return null;
  }

  return (
    <div className="page fade-in max-w-xl">
      <div>
        <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Account</h1>
        <p className="mt-1 text-sm text-slate-400">Signed in to Observatory with your StackPilot account.</p>
      </div>

      <div className="panel">
        <p className="panel-title">Profile</p>
        <dl className="m-0 grid gap-4 text-sm">
          <div>
            <dt className="text-xs text-slate-500">Name</dt>
            <dd className="mt-0.5 text-slate-100">{user.name}</dd>
          </div>
          <div>
            <dt className="text-xs text-slate-500">Email</dt>
            <dd className="mt-0.5 text-slate-100">{user.email}</dd>
          </div>
          <div>
            <dt className="text-xs text-slate-500">Plan</dt>
            <dd className="mt-0.5 text-slate-100">{plan ?? '—'}</dd>
          </div>
          <div>
            <dt className="text-xs text-slate-500">Metrics</dt>
            <dd className="mt-0.5 text-slate-100">{metricsEnabled ? 'Included on your plan' : 'Upgrade in the main dashboard'}</dd>
          </div>
          {session?.two_factor_enabled ? (
            <div>
              <dt className="text-xs text-slate-500">Two-factor authentication</dt>
              <dd className="mt-0.5 text-slate-100">Enabled on your account</dd>
            </div>
          ) : null}
        </dl>
      </div>

      <div className="panel">
        <p className="panel-title">Display</p>
        <label className="field-label" htmlFor="density">
          Density
        </label>
        <select
          id="density"
          className="field"
          value={density}
          onChange={(e) => setDensity(e.target.value === 'compact' ? 'compact' : 'comfortable')}
        >
          <option value="comfortable">Comfortable</option>
          <option value="compact">Grafana compact</option>
        </select>
        <p className="m-0 mt-2 text-xs text-slate-500">Compact tightens spacing for denser dashboards.</p>
      </div>

      <div className="flex flex-wrap gap-2">
        {links?.dashboard ? (
          <a className="btn-secondary" href={links.dashboard} target="_blank" rel="noopener noreferrer">
            Main dashboard
          </a>
        ) : null}
        <button type="button" className="btn-primary" onClick={() => void logout()}>
          Sign out
        </button>
      </div>
    </div>
  );
}
