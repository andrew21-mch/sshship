import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from 'react';
import { onUnauthorized } from '../api/authEvents';
import * as api from '../api/client';
import type { AuthUser, MeResponse } from '../api/types';

interface AuthState {
  user: AuthUser | null;
  plan: string | null;
  metricsEnabled: boolean;
  features: MeResponse['features'] | null;
  session: MeResponse['auth'] | null;
  links: MeResponse['links'] | null;
  loading: boolean;
  error: string | null;
  isAuthenticated: boolean;
  loginPassword: (email: string, password: string) => Promise<api.LoginResult>;
  loginTwoFactor: (challengeToken: string, code: string) => Promise<void>;
  logout: () => Promise<void>;
  refresh: () => Promise<void>;
  clearError: () => void;
}

const AuthContext = createContext<AuthState | null>(null);

function applyMe(
  setUser: (u: AuthUser | null) => void,
  setPlan: (p: string | null) => void,
  setMetricsEnabled: (v: boolean) => void,
  setFeatures: (f: MeResponse['features'] | null) => void,
  setSession: (s: MeResponse['auth'] | null) => void,
  setLinks: (l: MeResponse['links'] | null) => void,
  me: MeResponse | null,
): void {
  if (!me) {
    setUser(null);
    setPlan(null);
    setMetricsEnabled(false);
    setFeatures(null);
    setSession(null);
    setLinks(null);
    return;
  }
  setUser(me.user);
  setPlan(me.plan);
  setMetricsEnabled(me.features.metrics);
  setFeatures(me.features);
  setSession(me.auth);
  setLinks(me.links);
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [plan, setPlan] = useState<string | null>(null);
  const [metricsEnabled, setMetricsEnabled] = useState(false);
  const [features, setFeatures] = useState<MeResponse['features'] | null>(null);
  const [session, setSession] = useState<MeResponse['auth'] | null>(null);
  const [links, setLinks] = useState<MeResponse['links'] | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const refresh = useCallback(async () => {
    if (!api.getStoredToken()) {
      applyMe(setUser, setPlan, setMetricsEnabled, setFeatures, setSession, setLinks, null);
      setLoading(false);
      return;
    }
    try {
      const me = await api.fetchMe();
      applyMe(setUser, setPlan, setMetricsEnabled, setFeatures, setSession, setLinks, me);
      setError(null);
    } catch (e) {
      applyMe(setUser, setPlan, setMetricsEnabled, setFeatures, setSession, setLinks, null);
      setError(e instanceof Error ? e.message : 'Session expired');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  useEffect(() => {
    return onUnauthorized(() => {
      applyMe(setUser, setPlan, setMetricsEnabled, setFeatures, setSession, setLinks, null);
      setError('Your session expired. Please sign in again.');
    });
  }, []);

  useEffect(() => {
    const onFocus = () => {
      if (api.getStoredToken()) {
        void refresh();
      }
    };
    window.addEventListener('focus', onFocus);
    return () => window.removeEventListener('focus', onFocus);
  }, [refresh]);

  const loginPassword = useCallback(
    async (email: string, password: string) => {
      setLoading(true);
      setError(null);
      try {
        const result = await api.loginWithPassword(email, password);
        if (api.isTwoFactorChallenge(result)) {
          setLoading(false);
          return result;
        }
        await refresh();
        return result;
      } catch (e) {
        setError(e instanceof Error ? e.message : 'Login failed');
        setLoading(false);
        throw e;
      }
    },
    [refresh],
  );

  const loginTwoFactor = useCallback(
    async (challengeToken: string, code: string) => {
      setLoading(true);
      setError(null);
      try {
        await api.loginWithTwoFactor(challengeToken, code);
        await refresh();
      } catch (e) {
        setError(e instanceof Error ? e.message : 'Invalid code');
        setLoading(false);
        throw e;
      }
    },
    [refresh],
  );

  const logout = useCallback(async () => {
    await api.logout();
    applyMe(setUser, setPlan, setMetricsEnabled, setFeatures, setSession, setLinks, null);
    setError(null);
  }, []);

  const clearError = useCallback(() => setError(null), []);

  const value = useMemo(
    () => ({
      user,
      plan,
      metricsEnabled,
      features,
      session,
      links,
      loading,
      error,
      isAuthenticated: Boolean(user),
      loginPassword,
      loginTwoFactor,
      logout,
      refresh,
      clearError,
    }),
    [
      user,
      plan,
      metricsEnabled,
      features,
      session,
      links,
      loading,
      error,
      loginPassword,
      loginTwoFactor,
      logout,
      refresh,
      clearError,
    ],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used within AuthProvider');
  return ctx;
}
