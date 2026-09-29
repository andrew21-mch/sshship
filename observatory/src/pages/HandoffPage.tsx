import { useEffect, useState } from 'react';
import { Navigate, useNavigate, useSearchParams } from 'react-router-dom';
import { loginWithHandoff } from '../api/client';
import { useAuth } from '../context/AuthContext';

function safeNext(raw: string | null): string {
  if (!raw || !raw.startsWith('/') || raw.startsWith('//')) return '/';
  if (raw.includes('://') || raw.includes('\\')) return '/';
  return raw.slice(0, 200);
}

export function HandoffPage() {
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const { user, loading, refresh } = useAuth();
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);

  const code = searchParams.get('code');
  const next = safeNext(searchParams.get('next'));

  useEffect(() => {
    if (!code) {
      setError('Missing handoff code. Open Observatory from the sshship dashboard.');
      return;
    }

    let cancelled = false;
    (async () => {
      try {
        await loginWithHandoff(code);
        await refresh();
        if (!cancelled) {
          setDone(true);
          navigate(next, { replace: true });
        }
      } catch (e) {
        if (!cancelled) {
          setError(e instanceof Error ? e.message : 'Handoff failed');
        }
      }
    })();

    return () => {
      cancelled = true;
    };
  }, [code, next, navigate, refresh]);

  if (!loading && user && done) {
    return <Navigate to={next} replace />;
  }

  return (
    <div className="hero-atmosphere flex min-h-full items-center justify-center px-4">
      <div className="w-full max-w-md rounded-xl border border-[#2a2d33] bg-[#111214]/90 p-6 text-center">
        {error ? (
          <>
            <h1 className="font-display m-0 text-lg font-semibold text-slate-50">Sign-in handoff failed</h1>
            <p className="mt-2 text-sm text-red-300">{error}</p>
            <a href="/login" className="btn-primary mt-4 inline-flex">
              Sign in manually
            </a>
          </>
        ) : (
          <>
            <h1 className="font-display m-0 text-lg font-semibold text-slate-50">Opening Observatory…</h1>
            <p className="mt-2 text-sm text-slate-500">Completing secure handoff from the dashboard.</p>
          </>
        )}
      </div>
    </div>
  );
}
