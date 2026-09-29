import { useState, type FormEvent } from 'react';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { isTwoFactorChallenge } from '../api/client';
import { useAuth } from '../context/AuthContext';

function dashboardUrl(): string {
  return import.meta.env.VITE_DASHBOARD_URL?.replace(/\/$/, '') ?? '';
}

export function LoginPage() {
  const { user, loading, error, loginPassword, loginTwoFactor, clearError } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const redirectTo = (location.state as { from?: string } | null)?.from ?? '/';

  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [otp, setOtp] = useState('');
  const [challengeToken, setChallengeToken] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [localError, setLocalError] = useState<string | null>(null);

  if (!loading && user) {
    return <Navigate to={redirectTo} replace />;
  }

  const needsOtp = challengeToken !== null;

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    setSubmitting(true);
    setLocalError(null);
    clearError();
    try {
      if (needsOtp && challengeToken) {
        await loginTwoFactor(challengeToken, otp.trim());
        navigate(redirectTo, { replace: true });
        return;
      }

      const result = await loginPassword(email.trim(), password);
      if (isTwoFactorChallenge(result)) {
        setChallengeToken(result.challenge_token);
        setOtp('');
        return;
      }
      navigate(redirectTo, { replace: true });
    } catch (err) {
      setLocalError(err instanceof Error ? err.message : 'Sign in failed');
    } finally {
      setSubmitting(false);
    }
  }

  function backToPassword() {
    setChallengeToken(null);
    setOtp('');
    setLocalError(null);
    clearError();
  }

  const message = localError ?? error;
  const dash = dashboardUrl();

  return (
    <div className="hero-atmosphere relative flex min-h-full items-center justify-center p-6">
      <div className="pointer-events-none absolute inset-0 blue-sprinkle opacity-40" aria-hidden="true" />
      <div className="panel fade-in relative w-full max-w-md">
        <h1 className="font-display m-0 text-2xl font-semibold text-slate-50">Observatory</h1>
        <p className="mt-2 text-sm text-slate-400">
          {needsOtp
            ? 'Enter the 6-digit code from your authenticator app, or a recovery code.'
            : 'Sign in with your StackPilot email and password.'}
        </p>

        {message ? (
          <div className="mt-4 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{message}</div>
        ) : null}

        <form className="mt-6 space-y-4" onSubmit={onSubmit}>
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
              <p className="mt-1.5 text-[11px] text-slate-500">Signed in as {email}</p>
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

        {!needsOtp && dash ? (
          <p className="mb-0 mt-4 text-xs text-slate-500">
            <a className="text-sky-400 hover:text-sky-300" href={`${dash}/forgot-password`} target="_blank" rel="noopener noreferrer">
              Forgot password?
            </a>
          </p>
        ) : null}
      </div>
    </div>
  );
}
