const SOUND_PREF_KEY = 'observatory_alert_sound';
const SEEN_ALERTS_KEY = 'observatory_seen_alert_ids';
const SEEN_INCIDENTS_KEY = 'observatory_seen_open_incident_ids';

let audioCtx: AudioContext | null = null;
let unlocked = false;

function getCtx(): AudioContext | null {
  if (typeof window === 'undefined') return null;
  const AC = window.AudioContext || (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
  if (!AC) return null;
  if (!audioCtx) audioCtx = new AC();
  return audioCtx;
}

/** Browsers block audio until a user gesture — call from click/keydown. */
export async function unlockAlertAudio(): Promise<void> {
  const ctx = getCtx();
  if (!ctx) return;
  if (ctx.state === 'suspended') {
    try {
      await ctx.resume();
    } catch {
      return;
    }
  }
  unlocked = ctx.state === 'running';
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
  if (on) void unlockAlertAudio();
}

function tone(ctx: AudioContext, freq: number, start: number, dur: number, gain = 0.08): void {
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

/** Soft two-tone chime for new alerts / incidents. */
export function playAlertChime(kind: 'alert' | 'critical' = 'alert'): void {
  if (!isAlertSoundEnabled() || !unlocked) return;
  const ctx = getCtx();
  if (!ctx || ctx.state !== 'running') return;

  const t0 = ctx.currentTime;
  if (kind === 'critical') {
    tone(ctx, 880, t0, 0.14, 0.1);
    tone(ctx, 660, t0 + 0.16, 0.18, 0.1);
    tone(ctx, 520, t0 + 0.36, 0.22, 0.09);
  } else {
    tone(ctx, 740, t0, 0.12, 0.07);
    tone(ctx, 980, t0 + 0.14, 0.16, 0.07);
  }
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

/**
 * Compare latest unread alert ids to what we've already announced this tab session.
 * First poll seeds silently (no blast on page load).
 */
export function noticeNewUnreadAlerts(
  alerts: Array<{ id: number; type: string; read_at: string | null }>,
): void {
  const unread = alerts.filter((a) => !a.read_at);
  const ids = new Set(unread.map((a) => a.id));
  const seen = readIdSet(SEEN_ALERTS_KEY);

  if (seen.size === 0 && ids.size > 0) {
    writeIdSet(SEEN_ALERTS_KEY, ids);
    return;
  }

  const fresh = unread.filter((a) => !seen.has(a.id));
  if (fresh.length === 0) {
    writeIdSet(SEEN_ALERTS_KEY, new Set([...seen, ...ids]));
    return;
  }

  const critical = fresh.some((a) => a.type === 'critical');
  playAlertChime(critical ? 'critical' : 'alert');
  writeIdSet(SEEN_ALERTS_KEY, new Set([...seen, ...ids]));
}

export function noticeNewOpenIncidents(incidentIds: number[]): void {
  const ids = new Set(incidentIds);
  const seen = readIdSet(SEEN_INCIDENTS_KEY);

  if (seen.size === 0 && ids.size > 0) {
    writeIdSet(SEEN_INCIDENTS_KEY, ids);
    return;
  }

  const fresh = [...ids].filter((id) => !seen.has(id));
  if (fresh.length === 0) {
    writeIdSet(SEEN_INCIDENTS_KEY, new Set([...seen, ...ids]));
    return;
  }

  playAlertChime('critical');
  writeIdSet(SEEN_INCIDENTS_KEY, new Set([...seen, ...ids]));
}

export function isAlertAudioUnlocked(): boolean {
  return unlocked;
}
