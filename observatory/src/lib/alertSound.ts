const SOUND_PREF_KEY = 'observatory_alert_sound';
const SEEN_ALERTS_KEY = 'observatory_seen_alert_ids';
const SEEN_INCIDENTS_KEY = 'observatory_seen_open_incident_ids';
const SEEDED_ALERTS_KEY = 'observatory_alert_sound_seeded';
const SEEDED_INCIDENTS_KEY = 'observatory_incident_sound_seeded';

let audioCtx: AudioContext | null = null;
let unlocked = false;
let pendingKind: 'alert' | 'critical' | null = null;
const unlockListeners = new Set<(ok: boolean) => void>();

function getCtx(): AudioContext | null {
  if (typeof window === 'undefined') return null;
  const AC = window.AudioContext || (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
  if (!AC) return null;
  if (!audioCtx) audioCtx = new AC();
  return audioCtx;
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

export function subscribeAlertAudioUnlock(fn: (ok: boolean) => void): () => void {
  unlockListeners.add(fn);
  fn(unlocked);
  return () => unlockListeners.delete(fn);
}

/** Browsers block audio until a user gesture — call from click/keydown. */
export async function unlockAlertAudio(): Promise<boolean> {
  const ctx = getCtx();
  if (!ctx) return false;
  try {
    if (ctx.state === 'suspended') {
      await ctx.resume();
    }
    // Some browsers need a silent buffer to fully unlock.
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
  notifyUnlockListeners();
  if (unlocked && pendingKind) {
    const kind = pendingKind;
    pendingKind = null;
    playAlertChime(kind, { force: true });
  }
  return unlocked;
}

export function isAlertSoundEnabled(): boolean {
  try {
    const v = localStorage.getItem(SOUND_PREF_KEY);
    if (v === null) return true;
    return v === '1' || v === 'true';
  } catch {
    return true;
  }
}

export function setAlertSoundEnabled(on: boolean): void {
  try {
    localStorage.setItem(SOUND_PREF_KEY, on ? '1' : '0');
  } catch {
    /* ignore */
  }
  if (typeof window !== 'undefined') {
    window.dispatchEvent(new CustomEvent('observatory-alert-sound', { detail: { on } }));
  }
}

function tone(ctx: AudioContext, freq: number, start: number, dur: number, gain = 0.18): void {
  const osc = ctx.createOscillator();
  const g = ctx.createGain();
  osc.type = 'sine';
  osc.frequency.value = freq;
  g.gain.setValueAtTime(0.0001, start);
  g.gain.exponentialRampToValueAtTime(gain, start + 0.02);
  g.gain.exponentialRampToValueAtTime(0.0001, start + dur);
  osc.connect(g);
  g.connect(ctx.destination);
  osc.start(start);
  osc.stop(start + dur + 0.02);
}

function playNow(kind: 'alert' | 'critical'): boolean {
  const ctx = getCtx();
  if (!ctx || ctx.state !== 'running') return false;

  const t0 = ctx.currentTime;
  if (kind === 'critical') {
    tone(ctx, 880, t0, 0.16, 0.22);
    tone(ctx, 660, t0 + 0.18, 0.2, 0.2);
    tone(ctx, 520, t0 + 0.4, 0.24, 0.18);
  } else {
    tone(ctx, 740, t0, 0.14, 0.2);
    tone(ctx, 980, t0 + 0.16, 0.18, 0.18);
  }
  return true;
}

/** Soft two-tone chime for new alerts / incidents. */
export function playAlertChime(
  kind: 'alert' | 'critical' = 'alert',
  opts: { force?: boolean } = {},
): void {
  if (!opts.force && !isAlertSoundEnabled()) return;

  const ctx = getCtx();
  if (ctx?.state === 'suspended') {
    void ctx.resume().then(() => {
      unlocked = ctx.state === 'running';
      notifyUnlockListeners();
      if (unlocked) playNow(kind);
      else pendingKind = kind;
    });
    pendingKind = kind;
    return;
  }

  if (!ctx || ctx.state !== 'running') {
    pendingKind = kind;
    return;
  }

  unlocked = true;
  playNow(kind);
}

/** Unlock + audible confirmation (call from a click handler). */
export async function enableAndTestAlertSound(): Promise<boolean> {
  setAlertSoundEnabled(true);
  const ok = await unlockAlertAudio();
  if (ok) playAlertChime('alert', { force: true });
  return ok;
}

export function isAlertAudioUnlocked(): boolean {
  const ctx = getCtx();
  return unlocked && ctx?.state === 'running';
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

/**
 * Compare latest unread alert ids to what we've already announced this tab session.
 * First poll only seeds (no blast). Later polls chime for brand-new unread ids.
 */
export function noticeNewUnreadAlerts(
  alerts: Array<{ id: number; type: string; read_at: string | null }>,
): void {
  const unread = alerts.filter((a) => !a.read_at);
  const ids = new Set(unread.map((a) => a.id));
  const seen = readIdSet(SEEN_ALERTS_KEY);

  if (!isSeeded(SEEDED_ALERTS_KEY)) {
    writeIdSet(SEEN_ALERTS_KEY, ids);
    markSeeded(SEEDED_ALERTS_KEY);
    return;
  }

  const fresh = unread.filter((a) => !seen.has(a.id));
  writeIdSet(SEEN_ALERTS_KEY, new Set([...seen, ...ids]));
  if (fresh.length === 0) return;

  const critical = fresh.some((a) => a.type === 'critical');
  playAlertChime(critical ? 'critical' : 'alert');
}

export function noticeNewOpenIncidents(incidentIds: number[]): void {
  const ids = new Set(incidentIds);
  const seen = readIdSet(SEEN_INCIDENTS_KEY);

  if (!isSeeded(SEEDED_INCIDENTS_KEY)) {
    writeIdSet(SEEN_INCIDENTS_KEY, ids);
    markSeeded(SEEDED_INCIDENTS_KEY);
    return;
  }

  const fresh = [...ids].filter((id) => !seen.has(id));
  writeIdSet(SEEN_INCIDENTS_KEY, new Set([...seen, ...ids]));
  if (fresh.length === 0) return;

  playAlertChime('critical');
}
