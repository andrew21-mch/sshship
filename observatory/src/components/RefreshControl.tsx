import { refreshIntervalOptions, type RefreshChoice } from '../hooks/useRefreshInterval';

interface Props {
  value: RefreshChoice;
  onChange: (sec: RefreshChoice) => void;
}

export function RefreshControl({ value, onChange }: Props) {
  const options = refreshIntervalOptions();
  return (
    <div className="inline-flex items-center gap-1.5">
      <span className="hidden text-[11px] uppercase tracking-wide text-slate-600 sm:inline">Refresh</span>
      <div className="inline-flex rounded-md border border-[#2a2d33] bg-[#0b0c0e]/90 p-0.5">
        {options.map((sec) => {
          const active = value === sec;
          const label = sec === 0 ? 'Off' : `${sec}s`;
          return (
            <button
              key={sec}
              type="button"
              className={`rounded px-2 py-1 text-xs font-medium transition-colors ${
                active
                  ? 'bg-[#1f2937] text-sky-300 ring-1 ring-sky-500/20'
                  : 'text-slate-500 hover:bg-[#15171a] hover:text-slate-300'
              }`}
              onClick={() => onChange(sec)}
              aria-pressed={active}
            >
              {label}
            </button>
          );
        })}
      </div>
    </div>
  );
}
