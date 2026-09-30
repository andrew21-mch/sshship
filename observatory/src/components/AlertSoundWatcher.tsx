import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { fetchRecentAlerts, fetchUptimeIncidents } from '../api/client';
import { useAuth } from '../context/AuthContext';
import {
  enableAndTestAlertSound,
  isAlertAudioUnlocked,
  isAlertSoundEnabled,
  noticeNewOpenIncidents,
  noticeNewUnreadAlerts,
  setAlertSoundEnabled,
  subscribeAlertAudioUnlock,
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
 * Keep Observatory open with Sound on; click once so the browser unlocks audio.
 */
export function AlertSoundWatcher() {
  const { user } = useAuth();
  const enabled = Boolean(user);
  const visible = useDocumentVisible();
  const alertMs = visible ? 5_000 : 30_000;
  const incidentMs = visible ? 8_000 : 45_000;
  const [soundOn, setSoundOn] = useState(() => isAlertSoundEnabled());
  const [audioReady, setAudioReady] = useState(() => isAlertAudioUnlocked());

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

  useEffect(() => subscribeAlertAudioUnlock(setAudioReady), []);

  useEffect(() => {
    const onPref = () => setSoundOn(isAlertSoundEnabled());
    window.addEventListener('observatory-alert-sound', onPref);
    return () => window.removeEventListener('observatory-alert-sound', onPref);
  }, []);

  useEffect(() => {
    const unlock = () => {
      void unlockAlertAudio();
    };
    // Keep listening until unlocked — `once` was too easy to miss.
    window.addEventListener('pointerdown', unlock);
    window.addEventListener('keydown', unlock);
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

  if (!enabled || !soundOn || audioReady) return null;

  return (
    <div className="pointer-events-none fixed bottom-4 right-4 z-50 max-w-xs">
      <button
        type="button"
        className="pointer-events-auto rounded-lg border border-amber-500/40 bg-[#15171a] px-3 py-2 text-left text-xs text-amber-100 shadow-lg shadow-black/40"
        onClick={() => void enableAndTestAlertSound()}
      >
        <span className="font-semibold text-amber-200">Enable alert sound</span>
        <span className="mt-0.5 block text-[11px] text-slate-400">
          Click to unlock browser audio — you should hear a short test chime.
        </span>
      </button>
    </div>
  );
}

export function AlertSoundToggle({ className = '' }: { className?: string }) {
  const [on, setOn] = useState(() => isAlertSoundEnabled());
  const [ready, setReady] = useState(() => isAlertAudioUnlocked());
  const [hint, setHint] = useState<string | null>(null);

  useEffect(() => subscribeAlertAudioUnlock(setReady), []);

  const toggle = async () => {
    if (on) {
      setAlertSoundEnabled(false);
      setOn(false);
      setHint(null);
      return;
    }
    setOn(true);
    const ok = await enableAndTestAlertSound();
    setHint(ok ? 'Test chime played' : 'Click again / allow sound in the browser');
    window.setTimeout(() => setHint(null), 2500);
  };

  return (
    <div className="relative flex items-center gap-1.5">
      <button
        type="button"
        className={`inline-flex items-center gap-1.5 rounded-md border border-[#2a2d33] bg-[#0b0c0e]/80 px-2 py-1 text-[11px] font-medium text-slate-400 transition-colors hover:border-slate-600 hover:text-slate-200 ${className}`}
        onClick={() => void toggle()}
        title={
          on
            ? ready
              ? 'Mute alert sounds'
              : 'Sound on — click to test / unlock audio'
            : 'Enable alert sounds'
        }
        aria-pressed={on}
      >
        {on ? (
          <svg
            className={`h-3.5 w-3.5 ${ready ? 'text-sky-400' : 'text-amber-400'}`}
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
            strokeWidth="1.8"
          >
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
        <span className="hidden sm:inline">{on ? (ready ? 'Sound on' : 'Unlock sound') : 'Sound off'}</span>
      </button>
      {hint ? <span className="hidden text-[10px] text-slate-500 lg:inline">{hint}</span> : null}
    </div>
  );
}
