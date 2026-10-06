import { useEffect, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

interface Props {
  open: boolean;
  title: string;
  onClose: () => void;
  children: ReactNode;
}

export function ChartFullscreenModal({ open, title, onClose, children }: Props) {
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
    <div className="fixed inset-0 z-[100] flex flex-col bg-[#0b0c0e]/95 backdrop-blur-sm">
      <header className="flex shrink-0 items-center justify-between border-b border-[#2a2d33] px-4 py-3">
        <h2 className="m-0 text-sm font-semibold uppercase tracking-wide text-slate-300">{title}</h2>
        <button type="button" className="btn-secondary-sm" onClick={onClose}>
          Close
        </button>
      </header>
      <div className="dashboard-canvas flex-1 overflow-auto p-4 lg:p-6">{children}</div>
    </div>,
    document.body,
  );
}
