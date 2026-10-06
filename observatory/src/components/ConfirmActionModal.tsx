import { useEffect, useId, useState } from 'react';
import { createPortal } from 'react-dom';

interface Props {
  open: boolean;
  title: string;
  description: string;
  confirmLabel: string;
  /** Exact string the user must type to enable confirm (e.g. container name). */
  confirmText: string;
  confirmButtonLabel?: string;
  danger?: boolean;
  busy?: boolean;
  onClose: () => void;
  onConfirm: () => void;
}

export function ConfirmActionModal({
  open,
  title,
  description,
  confirmLabel,
  confirmText,
  confirmButtonLabel = 'Confirm',
  danger = true,
  busy = false,
  onClose,
  onConfirm,
}: Props) {
  const inputId = useId();
  const [typed, setTyped] = useState('');

  useEffect(() => {
    if (!open) {
      setTyped('');
      return;
    }
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && !busy) onClose();
    };
    const prevOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    window.addEventListener('keydown', onKey);
    return () => {
      document.body.style.overflow = prevOverflow;
      window.removeEventListener('keydown', onKey);
    };
  }, [open, busy, onClose]);

  if (!open || typeof document === 'undefined') return null;

  const matches = typed === confirmText;

  return createPortal(
    <div
      className="fixed inset-0 z-[110] flex items-center justify-center bg-[#0b0c0e]/85 p-3 backdrop-blur-sm"
      onClick={(e) => {
        if (e.target === e.currentTarget && !busy) onClose();
      }}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-label={title}
        className="w-full max-w-md overflow-hidden rounded-lg border border-[#2a2d33] bg-[#0f1114] shadow-2xl"
      >
        <header className="border-b border-[#2a2d33] px-4 py-3">
          <h2 className="m-0 text-sm font-semibold text-slate-200">{title}</h2>
          <p className="m-0 mt-1 text-xs leading-relaxed text-slate-500">{description}</p>
        </header>
        <div className="space-y-3 px-4 py-4">
          <label htmlFor={inputId} className="block text-[11px] font-medium text-slate-400">
            {confirmLabel}{' '}
            <span className="font-mono text-slate-200">{confirmText}</span>
          </label>
          <input
            id={inputId}
            type="text"
            autoComplete="off"
            spellCheck={false}
            autoFocus
            value={typed}
            disabled={busy}
            onChange={(e) => setTyped(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && matches && !busy) onConfirm();
            }}
            className="w-full rounded-md border border-[#2a2d33] bg-[#0b0c0e] px-3 py-2 font-mono text-sm text-slate-100 outline-none focus:border-sky-500/60"
            placeholder={confirmText}
          />
        </div>
        <footer className="flex justify-end gap-2 border-t border-[#2a2d33] px-4 py-3">
          <button type="button" className="btn-secondary-sm" onClick={onClose} disabled={busy}>
            Cancel
          </button>
          <button
            type="button"
            disabled={!matches || busy}
            onClick={onConfirm}
            className={
              danger
                ? 'rounded-md bg-red-600/90 px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-40 hover:bg-red-500'
                : 'btn-primary-sm disabled:opacity-40'
            }
          >
            {busy ? 'Working…' : confirmButtonLabel}
          </button>
        </footer>
      </div>
    </div>,
    document.body,
  );
}
