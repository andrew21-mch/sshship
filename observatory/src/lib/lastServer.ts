const LAST_SERVER_KEY = 'observatory.lastServerId';

export function rememberLastServerId(serverId: number): void {
  if (!Number.isFinite(serverId) || serverId <= 0) return;
  try {
    localStorage.setItem(LAST_SERVER_KEY, String(serverId));
  } catch {
    /* ignore */
  }
}

export function readLastServerId(): number | null {
  try {
    const raw = localStorage.getItem(LAST_SERVER_KEY);
    if (!raw) return null;
    const n = Number(raw);
    return Number.isFinite(n) && n > 0 ? n : null;
  } catch {
    return null;
  }
}
