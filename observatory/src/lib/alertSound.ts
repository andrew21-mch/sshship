export type AlertSoundId =
  | 'soft-chime'
  | 'bright-ping'
  | 'dual-beep'
  | 'glass'
  | 'radar'
  | 'alarm-pulse'
  | 'siren-lite'
  | 'klaxon';

export type AlertSeverity = 'alert' | 'critical';

export interface AlertSoundSettings {
  enabled: boolean;
  soundId: AlertSoundId;
  criticalSoundId: AlertSoundId;
  volume: number; // 0–1
  /** Keep repeating while unread alerts / open incidents remain. */
  persist: boolean;
  persistIntervalSec: number; // 5–60
}

export interface AlertSoundPreset {
  id: AlertSoundId;
  name: string;
  description: string;
  bestFor: 'alert' | 'critical' | 'either';
}

export const ALERT_SOUND_LIBRARY: AlertSoundPreset[] = [
  { id: 'soft-chime', name: 'Soft chime', description: 'Gentle two-tone ping', bestFor: 'alert' },
  { id: 'bright-ping', name: 'Bright ping', description: 'Short high attention tone', bestFor: 'alert' },
  { id: 'dual-beep', name: 'Dual beep', description: 'Classic ops double beep', bestFor: 'either' },
  { id: 'glass', name: 'Glass', description: 'Crisp glassy tap', bestFor: 'alert' },
  { id: 'radar', name: 'Radar', description: 'Sweeping blip', bestFor: 'either' },
  { id: 'alarm-pulse', name: 'Alarm pulse', description: 'Repeating urgency bursts', bestFor: 'critical' },
  { id: 'siren-lite', name: 'Siren lite', description: 'Rising/falling warning', bestFor: 'critical' },
  { id: 'klaxon', name: 'Klaxon', description: 'Harsh square alarm', bestFor: 'critical' },
];

const SETTINGS_KEY = 'observatory_alert_sound_settings';
const AUDIO_PRIMED_KEY = 'observatory_alert_audio_primed';
const SEEN_ALERTS_KEY = 'observatory_seen_alert_ids';
const SEEN_INCIDENTS_KEY = 'observatory_seen_open_incident_ids';
const SEEDED_ALERTS_KEY = 'observatory_alert_sound_seeded';
const SEEDED_INCIDENTS_KEY = 'observatory_incident_sound_seeded';

const DEFAULT_SETTINGS: AlertSoundSettings = {
  enabled: true,
  soundId: 'bright-ping',
  criticalSoundId: 'alarm-pulse',
  volume: 0.75,
  persist: true,
  persistIntervalSec: 10,
};

let audioCtx: AudioContext | null = null;
let unlocked = false;
let pendingSeverity: AlertSeverity | null = null;
let persistTimer: ReturnType<typeof setInterval> | null = null;
let persistActive = false;
let lastPersistSeverity: AlertSeverity = 'critical';

const unlockListeners = new Set<(ok: boolean) => void>();
const persistListeners = new Set<(active: boolean) => void>();
const settingsListeners = new Set<(s: AlertSoundSettings) => void>();

function getCtx(): AudioContext | null {
  if (typeof window === 'undefined') return null;
  const AC = window.AudioContext || (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
  if (!AC) return null;
  if (!audioCtx) audioCtx = new AC();
  return audioCtx;
}

function clampVolume(v: number): number {
  if (!Number.isFinite(v)) return DEFAULT_SETTINGS.volume;
  return Math.min(1, Math.max(0, v));
}

function emitSettings(s: AlertSoundSettings): void {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(new CustomEvent('observatory-alert-sound', { detail: s }));
  }
  for (const fn of settingsListeners) {
    try {
      fn(s);
    } catch {
      /* ignore */
    }
  }
}

function notifyUnlockListeners(): void {
  for (const fn of unlockListeners) {
    try {
      fn(unlocked);
    } catch {
      /* ignore */
    }
  }
}

function notifyPersistListeners(): void {
  for (const fn of persistListeners) {
    try {
      fn(persistActive);
    } catch {
      /* ignore */
    }
  }
}

export function subscribeAlertAudioUnlock(fn: (ok: boolean) => void): () => void {
  unlockListeners.add(fn);
  fn(unlocked);
  return () => unlockListeners.delete(fn);
}

export function subscribeAlertSoundSettings(fn: (s: AlertSoundSettings) => void): () => void {
  settingsListeners.add(fn);
  fn(getAlertSoundSettings());
  return () => settingsListeners.delete(fn);
}

export function subscribePersistentAlarm(fn: (active: boolean) => void): () => void {
  persistListeners.add(fn);
  fn(persistActive);
  return () => persistListeners.delete(fn);
}

export function getAlertSoundSettings(): AlertSoundSettings {
  try {
    const raw = localStorage.getItem(SETTINGS_KEY);
    if (!raw) {
      // Migrate legacy on/off flag
      const legacy = localStorage.getItem('observatory_alert_sound');
      if (legacy === '0' || legacy === 'false') {
        return { ...DEFAULT_SETTINGS, enabled: false };
      }
      return { ...DEFAULT_SETTINGS };
    }
    const parsed = JSON.parse(raw) as Partial<AlertSoundSettings>;
    const soundId = ALERT_SOUND_LIBRARY.some((p) => p.id === parsed.soundId)
      ? (parsed.soundId as AlertSoundId)
      : DEFAULT_SETTINGS.soundId;
    const criticalSoundId = ALERT_SOUND_LIBRARY.some((p) => p.id === parsed.criticalSoundId)
      ? (parsed.criticalSoundId as AlertSoundId)
      : DEFAULT_SETTINGS.criticalSoundId;
    return {
      enabled: parsed.enabled !== false,
      soundId,
      criticalSoundId,
      volume: clampVolume(parsed.volume ?? DEFAULT_SETTINGS.volume),
      persist: parsed.persist !== false,
      persistIntervalSec: Math.min(60, Math.max(5, Math.round(parsed.persistIntervalSec ?? 10))),
    };
  } catch {
    return { ...DEFAULT_SETTINGS };
  }
}

export function setAlertSoundSettings(patch: Partial<AlertSoundSettings>): AlertSoundSettings {
  const next = { ...getAlertSoundSettings(), ...patch };
  next.volume = clampVolume(next.volume);
  next.persistIntervalSec = Math.min(60, Math.max(5, Math.round(next.persistIntervalSec)));
  if (!ALERT_SOUND_LIBRARY.some((p) => p.id === next.soundId)) next.soundId = DEFAULT_SETTINGS.soundId;
  if (!ALERT_SOUND_LIBRARY.some((p) => p.id === next.criticalSoundId)) {
    next.criticalSoundId = DEFAULT_SETTINGS.criticalSoundId;
  }
  try {
    localStorage.setItem(SETTINGS_KEY, JSON.stringify(next));
    localStorage.setItem('observatory_alert_sound', next.enabled ? '1' : '0');
  } catch {
    /* ignore */
  }
  emitSettings(next);
  if (!next.enabled || !next.persist) stopPersistentAlarm();
  else if (persistActive) {
    // Restart timer with new interval
    stopPersistentAlarm();
    startPersistentAlarm(lastPersistSeverity);
  }
  return next;
}

export function isAlertSoundEnabled(): boolean {
  return getAlertSoundSettings().enabled;
}

export function setAlertSoundEnabled(on: boolean): void {
  setAlertSoundSettings({ enabled: on });
  if (!on) stopPersistentAlarm();
}

export async function unlockAlertAudio(): Promise<boolean> {
  const ctx = getCtx();
  if (!ctx) return false;
  try {
    if (ctx.state === 'suspended') await ctx.resume();
    if (ctx.state === 'running') {
      const buffer = ctx.createBuffer(1, 1, 22050);
      const src = ctx.createBufferSource();
      src.buffer = buffer;
      src.connect(ctx.destination);
      src.start(0);
    }
  } catch {
    unlocked = false;
    notifyUnlockListeners();
    return false;
  }
  unlocked = ctx.state === 'running';
  if (unlocked) markAlertAudioPrimed();
  notifyUnlockListeners();
  if (unlocked && pendingSeverity) {
    const kind = pendingSeverity;
    pendingSeverity = null;
    playAlertChime(kind, { force: true });
  }
  return unlocked;
}

export function isAlertAudioUnlocked(): boolean {
  const ctx = getCtx();
  return unlocked && ctx?.state === 'running';
}

/** True after the user has unlocked audio at least once on this browser. */
export function isAlertAudioPrimed(): boolean {
  try {
    return localStorage.getItem(AUDIO_PRIMED_KEY) === '1';
  } catch {
    return false;
  }
}

export function markAlertAudioPrimed(): void {
  try {
    localStorage.setItem(AUDIO_PRIMED_KEY, '1');
  } catch {
    /* ignore */
  }
}

export function clearAlertAudioPrimed(): void {
  try {
    localStorage.removeItem(AUDIO_PRIMED_KEY);
  } catch {
    /* ignore */
  }
}

function tone(
  ctx: AudioContext,
  freq: number,
  start: number,
  dur: number,
  gain: number,
  type: OscillatorType = 'sine',
): void {
  const osc = ctx.createOscillator();
  const g = ctx.createGain();
  osc.type = type;
  osc.frequency.setValueAtTime(freq, start);
  g.gain.setValueAtTime(0.0001, start);
  g.gain.exponentialRampToValueAtTime(Math.max(0.0001, gain), start + 0.015);
  g.gain.exponentialRampToValueAtTime(0.0001, start + dur);
  osc.connect(g);
  g.connect(ctx.destination);
  osc.start(start);
  osc.stop(start + dur + 0.02);
}

function sweep(
  ctx: AudioContext,
  from: number,
  to: number,
  start: number,
  dur: number,
  gain: number,
  type: OscillatorType = 'sine',
): void {
  const osc = ctx.createOscillator();
  const g = ctx.createGain();
  osc.type = type;
  osc.frequency.setValueAtTime(from, start);
  osc.frequency.linearRampToValueAtTime(to, start + dur);
  g.gain.setValueAtTime(0.0001, start);
  g.gain.exponentialRampToValueAtTime(Math.max(0.0001, gain), start + 0.02);
  g.gain.exponentialRampToValueAtTime(0.0001, start + dur);
  osc.connect(g);
  g.connect(ctx.destination);
  osc.start(start);
  osc.stop(start + dur + 0.02);
}

function playPreset(id: AlertSoundId, volume: number): boolean {
  const ctx = getCtx();
  if (!ctx || ctx.state !== 'running') return false;
  const t0 = ctx.currentTime;
  const v = clampVolume(volume);

  switch (id) {
    case 'soft-chime':
      tone(ctx, 740, t0, 0.14, 0.18 * v);
      tone(ctx, 980, t0 + 0.16, 0.2, 0.16 * v);
      break;
    case 'bright-ping':
      tone(ctx, 1320, t0, 0.1, 0.22 * v);
      tone(ctx, 1760, t0 + 0.11, 0.18, 0.16 * v);
      break;
    case 'dual-beep':
      tone(ctx, 880, t0, 0.12, 0.2 * v, 'triangle');
      tone(ctx, 880, t0 + 0.2, 0.12, 0.2 * v, 'triangle');
      break;
    case 'glass':
      tone(ctx, 1568, t0, 0.08, 0.2 * v);
      tone(ctx, 2093, t0 + 0.06, 0.22, 0.12 * v);
      tone(ctx, 2637, t0 + 0.14, 0.28, 0.08 * v);
      break;
    case 'radar':
      sweep(ctx, 420, 980, t0, 0.35, 0.16 * v);
      tone(ctx, 980, t0 + 0.36, 0.08, 0.14 * v);
      break;
    case 'alarm-pulse':
      for (let i = 0; i < 3; i++) {
        tone(ctx, 760, t0 + i * 0.22, 0.12, 0.24 * v, 'square');
      }
      break;
    case 'siren-lite':
      sweep(ctx, 600, 1100, t0, 0.35, 0.2 * v, 'sawtooth');
      sweep(ctx, 1100, 600, t0 + 0.35, 0.35, 0.18 * v, 'sawtooth');
      break;
    case 'klaxon':
      tone(ctx, 440, t0, 0.18, 0.22 * v, 'square');
      tone(ctx, 370, t0 + 0.2, 0.18, 0.22 * v, 'square');
      tone(ctx, 440, t0 + 0.4, 0.22, 0.2 * v, 'square');
      break;
    default:
      tone(ctx, 880, t0, 0.15, 0.2 * v);
  }
  return true;
}

function soundIdFor(severity: AlertSeverity, settings = getAlertSoundSettings()): AlertSoundId {
  return severity === 'critical' ? settings.criticalSoundId : settings.soundId;
}

function playNow(severity: AlertSeverity): boolean {
  const settings = getAlertSoundSettings();
  return playPreset(soundIdFor(severity, settings), settings.volume);
}

export function playAlertChime(severity: AlertSeverity = 'alert', opts: { force?: boolean } = {}): void {
  const settings = getAlertSoundSettings();
  if (!opts.force && !settings.enabled) return;

  const ctx = getCtx();
  if (ctx?.state === 'suspended') {
    pendingSeverity = severity;
    void ctx.resume().then(() => {
      unlocked = ctx.state === 'running';
      notifyUnlockListeners();
      if (unlocked) {
        playNow(severity);
        pendingSeverity = null;
      }
    });
    return;
  }

  if (!ctx || ctx.state !== 'running') {
    pendingSeverity = severity;
    return;
  }

  unlocked = true;
  playNow(severity);
}

/** Play a library preset (for settings preview). */
export async function previewAlertSound(id: AlertSoundId): Promise<boolean> {
  const ok = await unlockAlertAudio();
  if (!ok) return false;
  const settings = getAlertSoundSettings();
  return playPreset(id, settings.volume);
}

export async function enableAndTestAlertSound(): Promise<boolean> {
  setAlertSoundEnabled(true);
  const ok = await unlockAlertAudio();
  if (ok) playAlertChime('alert', { force: true });
  return ok;
}

export function isPersistentAlarmActive(): boolean {
  return persistActive;
}

export function startPersistentAlarm(severity: AlertSeverity = 'critical'): void {
  const settings = getAlertSoundSettings();
  if (!settings.enabled || !settings.persist) return;
  lastPersistSeverity = severity;
  if (persistTimer) {
    persistActive = true;
    notifyPersistListeners();
    return;
  }
  persistActive = true;
  notifyPersistListeners();
  playAlertChime(severity);
  persistTimer = setInterval(() => {
    if (!getAlertSoundSettings().enabled || !getAlertSoundSettings().persist) {
      stopPersistentAlarm();
      return;
    }
    playAlertChime(lastPersistSeverity);
  }, getAlertSoundSettings().persistIntervalSec * 1000);
}

export function stopPersistentAlarm(): void {
  if (persistTimer) {
    clearInterval(persistTimer);
    persistTimer = null;
  }
  const was = persistActive;
  persistActive = false;
  if (was) notifyPersistListeners();
}

/**
 * Keep repeating while there is unresolved noise; stop when clear.
 */
export function syncPersistentAlarm(hasActiveProblems: boolean, severity: AlertSeverity = 'critical'): void {
  const settings = getAlertSoundSettings();
  if (!settings.enabled || !settings.persist || !hasActiveProblems) {
    stopPersistentAlarm();
    return;
  }
  startPersistentAlarm(severity);
}

function readIdSet(key: string): Set<number> {
  try {
    const raw = sessionStorage.getItem(key);
    if (!raw) return new Set();
    const arr = JSON.parse(raw) as unknown;
    if (!Array.isArray(arr)) return new Set();
    return new Set(arr.filter((n): n is number => typeof n === 'number'));
  } catch {
    return new Set();
  }
}

function writeIdSet(key: string, ids: Set<number>): void {
  try {
    sessionStorage.setItem(key, JSON.stringify([...ids].slice(-200)));
  } catch {
    /* ignore */
  }
}

function isSeeded(key: string): boolean {
  try {
    return sessionStorage.getItem(key) === '1';
  } catch {
    return false;
  }
}

function markSeeded(key: string): void {
  try {
    sessionStorage.setItem(key, '1');
  } catch {
    /* ignore */
  }
}

export function noticeNewUnreadAlerts(
  alerts: Array<{ id: number; type: string; read_at: string | null }>,
): { unread: number; fresh: number; critical: boolean } {
  const unreadList = alerts.filter((a) => !a.read_at);
  const ids = new Set(unreadList.map((a) => a.id));
  const seen = readIdSet(SEEN_ALERTS_KEY);
  const criticalOpen = unreadList.some((a) => a.type === 'critical');

  if (!isSeeded(SEEDED_ALERTS_KEY)) {
    writeIdSet(SEEN_ALERTS_KEY, ids);
    markSeeded(SEEDED_ALERTS_KEY);
    return { unread: unreadList.length, fresh: 0, critical: criticalOpen };
  }

  const fresh = unreadList.filter((a) => !seen.has(a.id));
  writeIdSet(SEEN_ALERTS_KEY, new Set([...seen, ...ids]));
  if (fresh.length > 0) {
    const critical = fresh.some((a) => a.type === 'critical');
    playAlertChime(critical ? 'critical' : 'alert');
    if (getAlertSoundSettings().persist) startPersistentAlarm(critical ? 'critical' : 'alert');
  }
  return { unread: unreadList.length, fresh: fresh.length, critical: criticalOpen };
}

export function noticeNewOpenIncidents(incidentIds: number[]): { open: number; fresh: number } {
  const ids = new Set(incidentIds);
  const seen = readIdSet(SEEN_INCIDENTS_KEY);

  if (!isSeeded(SEEDED_INCIDENTS_KEY)) {
    writeIdSet(SEEN_INCIDENTS_KEY, ids);
    markSeeded(SEEDED_INCIDENTS_KEY);
    return { open: ids.size, fresh: 0 };
  }

  const fresh = [...ids].filter((id) => !seen.has(id));
  writeIdSet(SEEN_INCIDENTS_KEY, new Set([...seen, ...ids]));
  if (fresh.length > 0) {
    playAlertChime('critical');
    if (getAlertSoundSettings().persist) startPersistentAlarm('critical');
  }
  return { open: ids.size, fresh: fresh.length };
}
