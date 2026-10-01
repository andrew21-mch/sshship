import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ALERT_SOUND_LIBRARY,
  enableAndTestAlertSound,
  getAlertSoundSettings,
  isAlertAudioUnlocked,
  isPersistentAlarmActive,
  previewAlertSound,
  setAlertSoundSettings,
  stopPersistentAlarm,
  subscribeAlertAudioUnlock,
  subscribeAlertSoundSettings,
  subscribePersistentAlarm,
  type AlertSoundId,
  type AlertSoundSettings,
} from '../lib/alertSound';

export function AlertSoundSettingsPage() {
  const [settings, setSettings] = useState<AlertSoundSettings>(() => getAlertSoundSettings());
  const [ready, setReady] = useState(() => isAlertAudioUnlocked());
  const [persistActive, setPersistActive] = useState(() => isPersistentAlarmActive());
  const [status, setStatus] = useState<string | null>(null);

  useEffect(() => subscribeAlertSoundSettings(setSettings), []);
  useEffect(() => subscribeAlertAudioUnlock(setReady), []);
  useEffect(() => subscribePersistentAlarm(setPersistActive), []);

  const patch = (partial: Partial<AlertSoundSettings>) => {
    setSettings(setAlertSoundSettings(partial));
  };

  const unlockAndTest = async () => {
    const ok = await enableAndTestAlertSound();
    setStatus(ok ? 'Test played — audio unlocked.' : 'Browser blocked audio. Click again or check site permissions.');
  };

  const preview = async (id: AlertSoundId) => {
    patch({ enabled: true });
    const ok = await previewAlertSound(id);
    setStatus(ok ? `Preview: ${ALERT_SOUND_LIBRARY.find((p) => p.id === id)?.name}` : 'Unlock audio first (click Test).');
  };

  return (
    <div className="page fade-in max-w-2xl space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Alert sounds</h1>
          <p className="mt-1 text-sm text-slate-500">
            Pick tones, volume, and whether alarms keep repeating until you clear alerts.
          </p>
        </div>
        <Link to="/account" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
          ← Account
        </Link>
      </div>

      {status ? (
        <div className="rounded-lg border border-sky-500/30 bg-sky-500/10 px-4 py-3 text-sm text-sky-100">{status}</div>
      ) : null}

      {!ready ? (
        <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
          Browser audio is locked until you interact.{' '}
          <button type="button" className="font-semibold text-amber-50 underline" onClick={() => void unlockAndTest()}>
            Unlock &amp; test
          </button>
        </div>
      ) : null}

      <div className="panel space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <label className="flex items-center gap-2 text-sm text-slate-200">
            <input
              type="checkbox"
              checked={settings.enabled}
              onChange={(e) => patch({ enabled: e.target.checked })}
            />
            Enable alert sounds
          </label>
          <div className="flex flex-wrap gap-2">
            <button type="button" className="btn-secondary text-xs" onClick={() => void unlockAndTest()}>
              Test current sound
            </button>
            {persistActive ? (
              <button type="button" className="btn-secondary text-xs text-amber-200" onClick={() => stopPersistentAlarm()}>
                Silence now
              </button>
            ) : null}
          </div>
        </div>

        <div>
          <label className="field-label" htmlFor="volume">
            Volume ({Math.round(settings.volume * 100)}%)
          </label>
          <input
            id="volume"
            className="w-full accent-sky-400"
            type="range"
            min={0}
            max={100}
            value={Math.round(settings.volume * 100)}
            onChange={(e) => patch({ volume: Number(e.target.value) / 100 })}
          />
        </div>

        <label className="flex items-start gap-2 text-sm text-slate-300">
          <input
            type="checkbox"
            className="mt-0.5"
            checked={settings.persist}
            onChange={(e) => patch({ persist: e.target.checked })}
          />
          <span>
            <span className="block font-medium text-slate-100">Persistent alarm</span>
            <span className="text-xs text-slate-500">
              Keep repeating while unread alerts or open uptime incidents remain. Stops when you ack / recover, mute,
              or click Silence.
            </span>
          </span>
        </label>

        {settings.persist ? (
          <div>
            <label className="field-label" htmlFor="persist-interval">
              Repeat every {settings.persistIntervalSec}s
            </label>
            <input
              id="persist-interval"
              className="w-full accent-sky-400"
              type="range"
              min={5}
              max={60}
              step={1}
              value={settings.persistIntervalSec}
              onChange={(e) => patch({ persistIntervalSec: Number(e.target.value) })}
            />
          </div>
        ) : null}
      </div>

      <div className="panel space-y-3">
        <p className="panel-title">Sound library</p>
        <p className="m-0 text-xs text-slate-500">
          Built-in Web Audio tones (no download). Choose one for normal alerts and one for critical / incidents.
        </p>

        <div>
          <label className="field-label" htmlFor="sound-alert">
            Alert tone
          </label>
          <select
            id="sound-alert"
            className="field"
            value={settings.soundId}
            onChange={(e) => patch({ soundId: e.target.value as AlertSoundId })}
          >
            {ALERT_SOUND_LIBRARY.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </div>

        <div>
          <label className="field-label" htmlFor="sound-critical">
            Critical / incident tone
          </label>
          <select
            id="sound-critical"
            className="field"
            value={settings.criticalSoundId}
            onChange={(e) => patch({ criticalSoundId: e.target.value as AlertSoundId })}
          >
            {ALERT_SOUND_LIBRARY.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </div>

        <ul className="m-0 grid list-none gap-2 p-0 sm:grid-cols-2">
          {ALERT_SOUND_LIBRARY.map((p) => (
            <li
              key={p.id}
              className={`rounded-lg border px-3 py-2 ${
                settings.soundId === p.id || settings.criticalSoundId === p.id
                  ? 'border-sky-500/40 bg-sky-500/10'
                  : 'border-[#2a2d33] bg-[#0b0c0e]/50'
              }`}
            >
              <div className="flex items-start justify-between gap-2">
                <div>
                  <p className="m-0 text-sm font-medium text-slate-100">{p.name}</p>
                  <p className="m-0 mt-0.5 text-[11px] text-slate-500">{p.description}</p>
                  <p className="m-0 mt-1 text-[10px] uppercase tracking-wide text-slate-600">{p.bestFor}</p>
                </div>
                <button type="button" className="btn-secondary shrink-0 text-[11px]" onClick={() => void preview(p.id)}>
                  Preview
                </button>
              </div>
            </li>
          ))}
        </ul>
      </div>
    </div>
  );
}
