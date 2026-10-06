import { useEffect } from 'react';
import { createPortal } from 'react-dom';

interface Props {
  open: boolean;
  title: string;
  logs: string | null;
  loading: boolean;
  error: string | null;
  onClose: () => void;
  onRefresh?: () => void;
}

export function LogPeekModal({ open, title, logs, loading, error, onClose, onRefresh }: Props) {
  useEffect(() => {
    if (!open) return;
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

  if (!open || typeof document === 'undefined') return null;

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
        className="flex max-h-[min(85vh,720px)] w-full max-w-3xl flex-col overflow-hidden rounded-lg border border-[#2a2d33] bg-[#0f1114] shadow-2xl"
      >
        <header className="flex shrink-0 items-center justify-between gap-3 border-b border-[#2a2d33] px-4 py-3">
          <div className="min-w-0">
            <h2 className="m-0 truncate text-sm font-semibold text-slate-200">{title}</h2>
            <p className="m-0 mt-0.5 text-[11px] text-slate-500">Last lines via executor</p>
          </div>
          <div className="flex shrink-0 items-center gap-2">
            {onRefresh ? (
              <button type="button" className="btn-secondary-sm" onClick={onRefresh} disabled={loading}>
                Refresh
              </button>
            ) : null}
            <button type="button" className="btn-secondary-sm" onClick={onClose}>
              Close
            </button>
          </div>
        </header>
        <div className="observatory-scroll min-h-0 flex-1 overflow-auto p-3">
          {loading && !logs ? (
            <p className="m-0 font-mono text-xs text-slate-500">Fetching logs…</p>
          ) : error ? (
            <p className="m-0 text-sm text-red-300">{error}</p>
          ) : (
            <pre className="m-0 whitespace-pre-wrap break-words font-mono text-[11px] leading-relaxed text-slate-300">
              {logs?.trim() ? logs : 'No log output.'}
            </pre>
          )}
        </div>
      </div>
    </div>,
    document.body,
  );
}
