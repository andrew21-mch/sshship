import { useEffect, useRef, useState } from 'react';

interface Props {
  dataUpdatedAt: number;
  isFetching?: boolean;
  className?: string;
}

export function LastUpdated({ dataUpdatedAt, isFetching, className = '' }: Props) {
  const prev = useRef(dataUpdatedAt);
  const [pulse, setPulse] = useState(false);

  useEffect(() => {
    if (dataUpdatedAt && dataUpdatedAt !== prev.current) {
      prev.current = dataUpdatedAt;
      setPulse(true);
      const t = window.setTimeout(() => setPulse(false), 700);
      return () => window.clearTimeout(t);
    }
    return undefined;
  }, [dataUpdatedAt]);

  if (!dataUpdatedAt) return null;

  const label = new Date(dataUpdatedAt).toLocaleTimeString();

  return (
    <span
      className={`inline-flex items-center gap-1.5 text-xs text-slate-500 transition-colors ${pulse ? 'text-sky-400/90' : ''} ${className}`}
    >
      <span
        className={`inline-block h-1.5 w-1.5 rounded-full bg-slate-600 transition-all ${pulse ? 'scale-150 bg-sky-400 shadow-[0_0_8px_rgba(56,189,248,0.8)]' : ''}`}
        aria-hidden
      />
      {isFetching ? 'Refreshing…' : `Updated ${label}`}
    </span>
  );
}
