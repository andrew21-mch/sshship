import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { fetchRecentAlerts, fetchUptimeIncidents } from '../api/client';
import { useAuth } from '../context/AuthContext';
import {
  isAlertSoundEnabled,
  noticeNewOpenIncidents,
  noticeNewUnreadAlerts,
  setAlertSoundEnabled,
  unlockAlertAudio,
} from '../lib/alertSound';

function useDocumentVisible(): boolean {
  const [visible, setVisible] = useState(
    typeof document === 'undefined' ? true : document.visibilityState === 'visible',
  );
  useEffect(() => {
    const onVis = () => setVisible(document.visibilityState === 'visible');
    document.addEventListener('visibilitychange', onVis);
    return () => document.removeEventListener('visibilitychange', onVis);
  }, []);
  return visible;
}

/**
 * Polls alerts + open incidents and chimes on new edges.
 * Not websocket-realtime — ~5s while the tab is focused, slower in background.
 * Keep Observatory open (Sound on) to hear alerts.
 */
export function AlertSoundWatcher() {
  const { user } = useAuth();
  const enabled = Boolean(user);
  const visible = useDocumentVisible();
  const alertMs = visible ? 5_000 : 30_000;
  const incidentMs = visible ? 8_000 : 45_000;

  const alerts = useQuery({
    queryKey: ['alerts', 'sound-watch'],
    queryFn: () => fetchRecentAlerts(30),
    enabled,
    refetchInterval: alertMs,
    staleTime: 2_000,
    refetchIntervalInBackground: true,
  });

  const incidents = useQuery({
    queryKey: ['uptime-incidents', 'sound-watch', 'open'],
    queryFn: () => fetchUptimeIncidents('open', 40),
    enabled,
    refetchInterval: incidentMs,
    staleTime: 3_000,
    refetchIntervalInBackground: true,
  });

  useEffect(() => {
    const unlock = () => {
      void unlockAlertAudio();
    };
    window.addEventListener('pointerdown', unlock, { once: true });
    window.addEventListener('keydown', unlock, { once: true });
    return () => {
      window.removeEventListener('pointerdown', unlock);
      window.removeEventListener('keydown', unlock);
    };
  }, []);

  useEffect(() => {
    if (!alerts.data?.alerts) return;
    noticeNewUnreadAlerts(alerts.data.alerts);
  }, [alerts.data]);

  useEffect(() => {
    if (!incidents.data?.incidents) return;
    noticeNewOpenIncidents(incidents.data.incidents.map((i) => i.id));
  }, [incidents.data]);

  return null;
}

export function AlertSoundToggle({ className = '' }: { className?: string }) {
  const [on, setOn] = useState(() => isAlertSoundEnabled());

  const toggle = () => {
    const next = !on;
    setAlertSoundEnabled(next);
    setOn(next);
    if (next) void unlockAlertAudio();
  };

  return (
    <button
      type="button"
      className={`inline-flex items-center gap-1.5 rounded-md border border-[#2a2d33] bg-[#0b0c0e]/80 px-2 py-1 text-[11px] font-medium text-slate-400 transition-colors hover:border-slate-600 hover:text-slate-200 ${className}`}
      onClick={toggle}
      title={on ? 'Mute alert sounds' : 'Enable alert sounds (polls every ~5s while this tab is open)'}
      aria-pressed={on}
    >
      {on ? (
        <svg className="h-3.5 w-3.5 text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="1.8">
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            d="M19.114 5.636a9 9 0 010 12.728M16.463 8.288a5.25 5.25 0 010 7.424M6.75 8.25l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z"
          />
        </svg>
      ) : (
        <svg className="h-3.5 w-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="1.8">
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            d="M17.25 9.75L19.5 12m0 0l2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z"
          />
        </svg>
      )}
      <span className="hidden sm:inline">{on ? 'Sound on' : 'Sound off'}</span>
    </button>
  );
}
