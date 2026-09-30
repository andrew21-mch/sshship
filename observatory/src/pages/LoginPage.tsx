import { useEffect, useState, type FormEvent } from 'react';
import { Link, Navigate, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { isTwoFactorChallenge, startSso } from '../api/client';
import sshshipMark from '../assets/sshship-mark.svg';
import { useAuth } from '../context/AuthContext';

function dashboardUrl(): string {
  return import.meta.env.VITE_DASHBOARD_URL?.replace(/\/$/, '') ?? '';
}

export function LoginPage() {
  const { user, loading, error, loginPassword, loginTwoFactor, clearError } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [searchParams] = useSearchParams();
  const redirectTo = (location.state as { from?: string } | null)?.from ?? searchParams.get('next') ?? '/';

  const preferSso = searchParams.get('sso') === '1' || Boolean(searchParams.get('sso_challenge'));
  const [mode, setMode] = useState<'password' | 'sso'>(preferSso ? 'sso' : 'password');

  const [email, setEmail] = useState(searchParams.get('email') ?? '');
  const [password, setPassword] = useState('');
  const [workspace, setWorkspace] = useState(searchParams.get('workspace') ?? '');
  const [otp, setOtp] = useState('');
  const [challengeToken, setChallengeToken] = useState<string | null>(searchParams.get('sso_challenge'));
  const [submitting, setSubmitting] = useState(false);
  const [localError, setLocalError] = useState<string | null>(searchParams.get('status'));

  useEffect(() => {
    if (preferSso) setMode('sso');
  }, [preferSso]);

  if (!loading && user) {
    return <Navigate to={redirectTo.startsWith('/') ? redirectTo : '/'} replace />;
  }

  const needsOtp = challengeToken !== null;

  async function onPasswordSubmit(e: FormEvent) {
    e.preventDefault();
    setSubmitting(true);
    setLocalError(null);
    clearError();
    try {
      if (needsOtp && challengeToken) {
        await loginTwoFactor(challengeToken, otp.trim());
        navigate(redirectTo.startsWith('/') ? redirectTo : '/', { replace: true });
        return;
      }

      const result = await loginPassword(email.trim(), password);
      if (isTwoFactorChallenge(result)) {
        setChallengeToken(result.challenge_token);
        setOtp('');
        return;
      }
      navigate(redirectTo.startsWith('/') ? redirectTo : '/', { replace: true });
    } catch (err) {
      setLocalError(err instanceof Error ? err.message : 'Sign in failed');
    } finally {
      setSubmitting(false);
    }
  }

  async function onSsoSubmit(e: FormEvent) {
    e.preventDefault();
    setSubmitting(true);
    setLocalError(null);
    clearError();
    try {
      const res = await startSso({
        email: email.trim() || undefined,
        workspace: workspace.trim() || undefined,
        next: redirectTo.startsWith('/') ? redirectTo : '/',
      });
      window.location.assign(res.authorization_url);
    } catch (err) {
      setLocalError(err instanceof Error ? err.message : 'SSO start failed');
      setSubmitting(false);
    }
  }

  function backToPassword() {
    setChallengeToken(null);
    setOtp('');
    setLocalError(null);
    clearError();
    setMode('password');
  }

  const message = localError ?? error;
  const dash = dashboardUrl();

  return (
    <div className="hero-atmosphere relative flex min-h-full items-center justify-center p-6">
      <div className="pointer-events-none absolute inset-0 blue-sprinkle opacity-40" aria-hidden="true" />
      <div className="panel fade-in relative w-full max-w-md">
        <div className="flex items-center gap-3">
          <img src={sshshipMark} alt="sshship" className="h-10 w-10 rounded-xl shadow-sm ring-1 ring-emerald-500/25" />
          <div>
            <h1 className="font-display m-0 text-2xl font-semibold tracking-tight text-slate-50">Observatory</h1>
            <p className="m-0 text-xs text-slate-500">
              sshship<span className="text-emerald-400/90">.cloud</span>
            </p>
          </div>
        </div>
        <p className="mt-3 text-sm text-slate-400">
          {needsOtp
            ? 'Enter the 6-digit code from your authenticator app, or a recovery code.'
            : mode === 'sso'
              ? 'Continue with your workspace identity provider.'
              : 'Live metrics, uptime, and fleet health.'}
        </p>

        {message ? (
          <div className="mt-4 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{message}</div>
        ) : null}

        {!needsOtp ? (
          <div className="mt-5 grid grid-cols-2 gap-2">
            <button
              type="button"
              className={`rounded-lg border px-3 py-2 text-xs font-semibold transition-colors ${
                mode === 'password'
                  ? 'border-sky-500/40 bg-sky-500/10 text-sky-200'
                  : 'border-slate-700 text-slate-400 hover:bg-slate-800'
              }`}
              onClick={() => setMode('password')}
            >
              Password
            </button>
            <button
              type="button"
              className={`rounded-lg border px-3 py-2 text-xs font-semibold transition-colors ${
                mode === 'sso'
                  ? 'border-sky-500/40 bg-sky-500/10 text-sky-200'
                  : 'border-slate-700 text-slate-400 hover:bg-slate-800'
              }`}
              onClick={() => setMode('sso')}
            >
              SSO
            </button>
          </div>
        ) : null}

        {mode === 'sso' && !needsOtp ? (
          <form className="mt-6 space-y-4" onSubmit={onSsoSubmit}>
            <div>
              <label className="field-label" htmlFor="sso-email">
                Work email
              </label>
              <input
                id="sso-email"
                className="field"
                type="email"
                autoComplete="username"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="you@company.com"
              />
            </div>
            <div>
              <label className="field-label" htmlFor="workspace">
                Workspace slug <span className="font-normal text-slate-500">(if domain is shared)</span>
              </label>
              <input
                id="workspace"
                className="field font-mono"
                type="text"
                value={workspace}
                onChange={(e) => setWorkspace(e.target.value)}
                placeholder="acme"
              />
            </div>
            <button type="submit" className="btn-primary w-full" disabled={submitting || loading || (!email.trim() && !workspace.trim())}>
              {submitting ? 'Redirecting…' : 'Continue to identity provider'}
            </button>
          </form>
        ) : (
          <form className="mt-6 space-y-4" onSubmit={onPasswordSubmit}>
            {!needsOtp ? (
              <>
                <div>
                  <label className="field-label" htmlFor="email">
                    Email
                  </label>
                  <input
                    id="email"
                    className="field"
                    type="email"
                    autoComplete="username"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    required
                  />
                </div>
                <div>
                  <label className="field-label" htmlFor="password">
                    Password
                  </label>
                  <input
                    id="password"
                    className="field"
                    type="password"
                    autoComplete="current-password"
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    required
                  />
                </div>
              </>
            ) : (
              <div>
                <label className="field-label" htmlFor="otp">
                  Authentication code
                </label>
                <input
                  id="otp"
                  className="field font-mono tracking-widest"
                  type="text"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  autoFocus
                  placeholder="123456"
                  value={otp}
                  onChange={(e) => setOtp(e.target.value)}
                  required
                />
                <p className="mt-1.5 text-[11px] text-slate-500">Signed in as {email || 'your account'}</p>
              </div>
            )}

            <button type="submit" className="btn-primary w-full" disabled={submitting || loading}>
              {submitting ? 'Please wait…' : needsOtp ? 'Verify and continue' : 'Sign in'}
            </button>

            {needsOtp ? (
              <button type="button" className="btn-secondary w-full" onClick={backToPassword} disabled={submitting}>
                Back
              </button>
            ) : null}
          </form>
        )}

        {!needsOtp && dash ? (
          <p className="mb-0 mt-4 text-xs text-slate-500">
            <a className="text-sky-400 hover:text-sky-300" href={`${dash}/forgot-password`} target="_blank" rel="noopener noreferrer">
              Forgot password?
            </a>
            {' · '}
            <Link className="text-sky-400 hover:text-sky-300" to="/login" onClick={() => setMode(mode === 'sso' ? 'password' : 'sso')}>
              {mode === 'sso' ? 'Use password' : 'Use SSO'}
            </Link>
          </p>
        ) : null}
      </div>
    </div>
  );
}
