import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { fetchRecentAlerts, fetchUptimeIncidents } from '../api/client';
import { useAuth } from '../context/AuthContext';
import {
  enableAndTestAlertSound,
  isAlertAudioPrimed,
  isAlertAudioUnlocked,
  isAlertSoundEnabled,
  isPersistentAlarmActive,
  noticeNewOpenIncidents,
  noticeNewUnreadAlerts,
  setAlertSoundEnabled,
  stopPersistentAlarm,
  subscribeAlertAudioUnlock,
  subscribeAlertSoundSettings,
  subscribePersistentAlarm,
  syncPersistentAlarm,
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

export function AlertSoundWatcher() {
  const { user } = useAuth();
  const enabled = Boolean(user);
  const visible = useDocumentVisible();
  const alertMs = visible ? 5_000 : 30_000;
  const incidentMs = visible ? 8_000 : 45_000;
  const [soundOn, setSoundOn] = useState(() => isAlertSoundEnabled());
  const [audioReady, setAudioReady] = useState(() => isAlertAudioUnlocked());
  const [persistActive, setPersistActive] = useState(() => isPersistentAlarmActive());
  const [unreadCount, setUnreadCount] = useState(0);
  const [openIncidents, setOpenIncidents] = useState(0);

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
  useEffect(() => subscribePersistentAlarm(setPersistActive), []);
  useEffect(() => subscribeAlertSoundSettings((s) => setSoundOn(s.enabled)), []);

  useEffect(() => {
    const unlock = () => {
      void unlockAlertAudio();
    };
    window.addEventListener('pointerdown', unlock);
    window.addEventListener('keydown', unlock);
    return () => {
      window.removeEventListener('pointerdown', unlock);
      window.removeEventListener('keydown', unlock);
    };
  }, []);

  useEffect(() => {
    if (!alerts.data?.alerts) return;
    const result = noticeNewUnreadAlerts(alerts.data.alerts);
    setUnreadCount(result.unread);
  }, [alerts.data]);

  useEffect(() => {
    if (!incidents.data?.incidents) return;
    const result = noticeNewOpenIncidents(incidents.data.incidents.map((i) => i.id));
    setOpenIncidents(result.open);
  }, [incidents.data]);

  useEffect(() => {
    const hasProblems = unreadCount > 0 || openIncidents > 0;
    const critical = openIncidents > 0 || (alerts.data?.alerts ?? []).some((a) => !a.read_at && a.type === 'critical');
    syncPersistentAlarm(hasProblems && soundOn, critical ? 'critical' : 'alert');
  }, [unreadCount, openIncidents, soundOn, alerts.data]);

  if (!enabled) return null;

  if (persistActive && soundOn) {
    return (
      <div className="pointer-events-none fixed bottom-4 right-4 z-50 max-w-xs space-y-2">
        <div className="pointer-events-auto rounded-lg border border-red-500/40 bg-[#15171a] px-3 py-2 text-left text-xs text-red-100 shadow-lg shadow-black/40">
          <div className="flex items-start justify-between gap-2">
            <div>
              <span className="font-semibold text-red-200">Alarm repeating</span>
              <span className="mt-0.5 block text-[11px] text-slate-400">
                {unreadCount || openIncidents
                  ? `${unreadCount} unread · ${openIncidents} open incident${openIncidents === 1 ? '' : 's'}`
                  : 'Active alert condition'}
              </span>
            </div>
            <button type="button" className="btn-secondary shrink-0 text-[11px]" onClick={() => stopPersistentAlarm()}>
              Silence
            </button>
          </div>
          <Link to="/settings/sounds" className="mt-2 inline-block text-[11px] text-sky-400 hover:text-sky-300">
            Sound settings →
          </Link>
        </div>
      </div>
    );
  }

  // Settings persist in localStorage; AudioContext cannot. After the user unlocks once,
  // stop nagging on every refresh — top-bar "Unlock" + first click still re-arm audio.
  if (!soundOn || audioReady || isAlertAudioPrimed()) return null;

  return (
    <div className="pointer-events-none fixed bottom-4 right-4 z-50 max-w-xs">
      <button
        type="button"
        className="pointer-events-auto rounded-lg border border-amber-500/40 bg-[#15171a] px-3 py-2 text-left text-xs text-amber-100 shadow-lg shadow-black/40"
        onClick={() => void enableAndTestAlertSound()}
      >
        <span className="font-semibold text-amber-200">Enable alert sound</span>
        <span className="mt-0.5 block text-[11px] text-slate-400">
          Click once to unlock audio. Preference is saved for this browser.
        </span>
      </button>
    </div>
  );
}

export function AlertSoundToggle({ className = '' }: { className?: string }) {
  const [on, setOn] = useState(() => isAlertSoundEnabled());
  const [ready, setReady] = useState(() => isAlertAudioUnlocked());
  const [persistActive, setPersistActive] = useState(() => isPersistentAlarmActive());
  const [hint, setHint] = useState<string | null>(null);

  useEffect(() => subscribeAlertAudioUnlock(setReady), []);
  useEffect(() => subscribePersistentAlarm(setPersistActive), []);
  useEffect(() => subscribeAlertSoundSettings((s) => setOn(s.enabled)), []);

  const toggle = async () => {
    if (on) {
      setAlertSoundEnabled(false);
      stopPersistentAlarm();
      setHint(null);
      return;
    }
    const ok = await enableAndTestAlertSound();
    setHint(ok ? 'Test played' : 'Allow sound in the browser');
    window.setTimeout(() => setHint(null), 2500);
  };

  return (
    <div className="relative flex items-center gap-1.5">
      {persistActive ? (
        <button
          type="button"
          className="rounded-md border border-red-500/40 bg-red-500/10 px-2 py-1 text-[11px] font-medium text-red-200"
          onClick={() => stopPersistentAlarm()}
          title="Silence repeating alarm"
        >
          Silence
        </button>
      ) : null}
      <button
        type="button"
        className={`inline-flex items-center gap-1.5 rounded-md border border-[#2a2d33] bg-[#0b0c0e]/80 px-2 py-1 text-[11px] font-medium text-slate-400 transition-colors hover:border-slate-600 hover:text-slate-200 ${className}`}
        onClick={() => void toggle()}
        title={on ? (ready ? 'Mute alert sounds' : 'Unlock / test sound') : 'Enable alert sounds'}
        aria-pressed={on}
      >
        <svg
          className={`h-3.5 w-3.5 ${on ? (ready ? 'text-sky-400' : 'text-amber-400') : 'text-slate-500'}`}
          fill="none"
          viewBox="0 0 24 24"
          stroke="currentColor"
          strokeWidth="1.8"
        >
          {on ? (
            <path
              strokeLinecap="round"
              strokeLinejoin="round"
              d="M19.114 5.636a9 9 0 010 12.728M16.463 8.288a5.25 5.25 0 010 7.424M6.75 8.25l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z"
            />
          ) : (
            <path
              strokeLinecap="round"
              strokeLinejoin="round"
              d="M17.25 9.75L19.5 12m0 0l2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z"
            />
          )}
        </svg>
        <span className="hidden sm:inline">{on ? (ready ? 'Sound on' : 'Unlock') : 'Sound off'}</span>
      </button>
      <Link
        to="/settings/sounds"
        className="hidden text-[11px] text-slate-500 no-underline hover:text-sky-300 sm:inline"
        title="Alert sound settings"
      >
        Library
      </Link>
      {hint ? <span className="hidden text-[10px] text-slate-500 lg:inline">{hint}</span> : null}
    </div>
  );
}
