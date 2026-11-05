import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import {
  downloadDockerLogs,
  downloadJournalLogs,
  downloadPm2Logs,
  fetchDockerLogs,
  fetchJournalLogs,
  fetchPm2Logs,
  openRuntimeLogStream,
  type LogStreamKind,
  type RuntimeLogOpts,
} from '../api/client';

export type LogPeekTarget = {
  kind: LogStreamKind;
  name: string;
};

interface Props {
  open: boolean;
  title: string;
  serverRef: string;
  target: LogPeekTarget | null;
  /** Deploy/admin token required for live SSE streams. */
  canStream?: boolean;
  onClose: () => void;
}

export function LogPeekModal({ open, title, serverRef, target, canStream = false, onClose }: Props) {
  const [lines, setLines] = useState(200);
  const [sinceMinutes, setSinceMinutes] = useState(240);
  const [filter, setFilter] = useState('');
  const [logs, setLogs] = useState<string>('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [status, setStatus] = useState<string | null>(null);
  const [streaming, setStreaming] = useState(false);
  const [downloading, setDownloading] = useState(false);
  const preRef = useRef<HTMLPreElement | null>(null);
  const streamAbort = useRef<(() => void) | null>(null);

  const stopStream = () => {
    streamAbort.current?.();
    streamAbort.current = null;
    setStreaming(false);
  };

  const opts = (): RuntimeLogOpts => ({
    lines,
    sinceMinutes: target?.kind === 'pm2' ? undefined : sinceMinutes || undefined,
    filter: filter.trim() || undefined,
  });

  const loadPeek = async () => {
    if (!target || !serverRef) return;
    stopStream();
    setLoading(true);
    setError(null);
    setStatus(null);
    try {
      const o = opts();
      const res =
        target.kind === 'docker'
          ? await fetchDockerLogs(serverRef, target.name, o)
          : target.kind === 'pm2'
            ? await fetchPm2Logs(serverRef, target.name, o)
            : await fetchJournalLogs(serverRef, target.name, o);
      setLogs(res.logs ?? '');
      requestAnimationFrame(() => {
        if (preRef.current) preRef.current.scrollTop = preRef.current.scrollHeight;
      });
    } catch (e) {
      setError((e as Error).message || 'Failed to load logs');
      setLogs('');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    if (!open) {
      stopStream();
      return;
    }
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    const prevOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    window.addEventListener('keydown', onKey);
    return () => {
      document.body.style.overflow = prevOverflow;
      window.removeEventListener('keydown', onKey);
    };
  }, [open, onClose]);

  useEffect(() => {
    if (!open || !target) return;
    setLogs('');
    setError(null);
    setStatus(null);
    void loadPeek();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, target?.kind, target?.name, serverRef]);

  useEffect(() => () => stopStream(), []);

  const onDownload = async () => {
    if (!target) return;
    setDownloading(true);
    setError(null);
    try {
      const o = { ...opts(), lines: Math.max(lines, 500) };
      if (target.kind === 'docker') await downloadDockerLogs(serverRef, target.name, o);
      else if (target.kind === 'pm2') await downloadPm2Logs(serverRef, target.name, o);
      else await downloadJournalLogs(serverRef, target.name, o);
      setStatus('Download started');
    } catch (e) {
      setError((e as Error).message || 'Download failed');
    } finally {
      setDownloading(false);
    }
  };

  const toggleStream = () => {
    if (!target) return;
    if (streaming) {
      stopStream();
      setStatus('Live stream stopped');
      return;
    }
    setError(null);
    setLogs('');
    setStatus('Starting live stream…');
    setStreaming(true);
    const handle = openRuntimeLogStream(serverRef, target.kind, target.name, {
      lines,
      onEvent: (event, data) => {
        if (event === 'info') {
          setStatus(data || 'Streaming…');
          return;
        }
        if (event === 'error') {
          setError(data || 'Stream error');
          stopStream();
          return;
        }
        setLogs((prev) => {
          const next = prev ? `${prev}${data}\n` : `${data}\n`;
          requestAnimationFrame(() => {
            if (preRef.current) preRef.current.scrollTop = preRef.current.scrollHeight;
          });
          return next;
        });
      },
      onError: (message) => {
        setError(message);
        stopStream();
      },
    });
    streamAbort.current = handle.abort;
    void handle.done.catch((e) => {
      if ((e as Error)?.name === 'AbortError') return;
      setError((e as Error).message || 'Stream ended');
      stopStream();
    });
  };

  if (!open || typeof document === 'undefined') return null;

  const showSince = target?.kind === 'docker' || target?.kind === 'journal';

  return createPortal(
    <div
      className="fixed inset-0 z-[100] flex items-center justify-center bg-[#0b0c0e]/85 p-3 backdrop-blur-sm"
      onClick={(e) => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-label={title}
        className="flex max-h-[min(90vh,820px)] w-full max-w-4xl flex-col overflow-hidden rounded-lg border border-[#2a2d33] bg-[#0f1114] shadow-2xl"
      >
        <header className="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-[#2a2d33] px-4 py-3">
          <div className="min-w-0">
            <h2 className="m-0 truncate text-sm font-semibold text-slate-200">{title}</h2>
            <p className="m-0 mt-0.5 text-[11px] text-slate-500">
              {streaming ? 'Live stream via executor' : 'Last lines via executor'}
              {status ? ` · ${status}` : ''}
            </p>
          </div>
          <div className="flex shrink-0 flex-wrap items-center gap-2">
            <button type="button" className="btn-secondary-sm" onClick={() => void loadPeek()} disabled={loading || streaming}>
              Refresh
            </button>
            <button type="button" className="btn-secondary-sm" onClick={() => void onDownload()} disabled={downloading || !target}>
              {downloading ? '…' : 'Download'}
            </button>
            {canStream ? (
              <button
                type="button"
                className={
                  streaming
                    ? 'btn-secondary-sm border-amber-500/40 text-amber-300'
                    : 'btn-secondary-sm'
                }
                onClick={toggleStream}
                disabled={!target}
              >
                {streaming ? 'Stop stream' : 'Live stream'}
              </button>
            ) : null}
            <button type="button" className="btn-secondary-sm" onClick={onClose}>
              Close
            </button>
          </div>
        </header>

        <div className="flex shrink-0 flex-wrap items-end gap-2 border-b border-[#2a2d33]/80 px-4 py-2">
          <label className="space-y-0.5 text-[10px] uppercase tracking-wider text-slate-500">
            Lines
            <input
              type="number"
              min={10}
              max={2000}
              className="block w-20 rounded border border-slate-700 bg-slate-950 px-2 py-1 text-xs text-slate-200"
              value={lines}
              disabled={streaming}
              onChange={(e) => setLines(Number(e.target.value) || 200)}
            />
          </label>
          {showSince ? (
            <label className="space-y-0.5 text-[10px] uppercase tracking-wider text-slate-500">
              Since (min)
              <input
                type="number"
                min={1}
                max={10080}
                className="block w-24 rounded border border-slate-700 bg-slate-950 px-2 py-1 text-xs text-slate-200"
                value={sinceMinutes}
                disabled={streaming}
                onChange={(e) => setSinceMinutes(Number(e.target.value) || 0)}
              />
            </label>
          ) : null}
          <label className="min-w-[160px] flex-1 space-y-0.5 text-[10px] uppercase tracking-wider text-slate-500">
            Filter
            <input
              type="text"
              placeholder="optional substring"
              className="block w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-xs text-slate-200"
              value={filter}
              disabled={streaming}
              onChange={(e) => setFilter(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') void loadPeek();
              }}
            />
          </label>
          <button
            type="button"
            className="btn-primary-sm"
            disabled={loading || streaming}
            onClick={() => void loadPeek()}
          >
            Apply
          </button>
        </div>

        <div className="observatory-scroll min-h-0 flex-1 overflow-auto p-3">
          {loading && !logs ? (
            <p className="m-0 font-mono text-xs text-slate-500">Fetching logs…</p>
          ) : error && !logs ? (
            <p className="m-0 text-sm text-red-300">{error}</p>
          ) : (
            <>
              {error ? <p className="mb-2 text-xs text-red-300">{error}</p> : null}
              <pre
                ref={preRef}
                className="m-0 max-h-full whitespace-pre-wrap break-words font-mono text-[11px] leading-relaxed text-slate-300"
              >
                {logs.trim() ? logs : streaming ? 'Waiting for stream…' : 'No log output.'}
              </pre>
            </>
          )}
        </div>
      </div>
    </div>,
    document.body,
  );
}
