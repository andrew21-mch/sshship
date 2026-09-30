const LAST_SERVER_KEY = 'observatory.lastServerId';

/** Prefer public_id; numeric ids still accepted for legacy bookmarks. */
export function rememberLastServer(ref: string | number): void {
  const value = String(ref).trim();
  if (!value) return;
  try {
    localStorage.setItem(LAST_SERVER_KEY, value);
  } catch {
    /* ignore */
  }
}

/** @deprecated use rememberLastServer */
export function rememberLastServerId(serverId: number): void {
  rememberLastServer(serverId);
}

export function readLastServerRef(): string | null {
  try {
    const raw = localStorage.getItem(LAST_SERVER_KEY);
    if (!raw || !raw.trim()) return null;
    return raw.trim();
  } catch {
    return null;
  }
}

/** @deprecated use readLastServerRef */
export function readLastServerId(): number | null {
  const ref = readLastServerRef();
  if (!ref) return null;
  const n = Number(ref);
  return Number.isFinite(n) && n > 0 ? n : null;
}

export function serverPath(ref: string | number): string {
  return `/servers/${ref}`;
}
