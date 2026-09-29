import { useCallback, useState } from 'react';

const STORAGE_KEY = 'observatory.refreshSec';
const ALLOWED = [0, 15, 30, 60] as const;

export type RefreshChoice = (typeof ALLOWED)[number];

export type RefreshIntervalMs = number | false;

function readStored(): RefreshChoice {
  const envDefault = Number(import.meta.env.VITE_DEFAULT_REFRESH_SEC);
  const fallback: RefreshChoice =
    envDefault === 0 || ALLOWED.includes(envDefault as RefreshChoice)
      ? (envDefault as RefreshChoice)
      : 30;
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (raw === null || raw === '') return fallback;
    const n = Number(raw);
    return ALLOWED.includes(n as RefreshChoice) ? (n as RefreshChoice) : fallback;
  } catch {
    return fallback;
  }
}

export function refreshIntervalOptions(): readonly RefreshChoice[] {
  return ALLOWED;
}

export function useRefreshInterval() {
  const [refreshSec, setRefreshSecState] = useState<RefreshChoice>(readStored);

  const setRefreshSec = useCallback((sec: RefreshChoice) => {
    setRefreshSecState(sec);
    try {
      localStorage.setItem(STORAGE_KEY, String(sec));
    } catch {
      /* ignore */
    }
  }, []);

  const refreshMs: RefreshIntervalMs = refreshSec === 0 ? false : refreshSec * 1000;

  return {
    refreshSec,
    refreshMs,
    setRefreshSec,
  };
}
