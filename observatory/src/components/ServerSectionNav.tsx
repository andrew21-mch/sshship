import { useEffect, useState } from 'react';

const SECTIONS = [
  { id: 'stats', label: 'Live' },
  { id: 'setup', label: 'Setup' },
  { id: 'rules', label: 'Rules' },
  { id: 'watches', label: 'Watches' },
  { id: 'log-alerts', label: 'Log alerts' },
  { id: 'charts', label: 'Charts' },
  { id: 'runtime', label: 'Runtime' },
] as const;

export function ServerSectionNav() {
  const [active, setActive] = useState<string>('stats');

  useEffect(() => {
    const ids = SECTIONS.map((s) => s.id);
    const elements = ids
      .map((id) => document.getElementById(id))
      .filter((el): el is HTMLElement => Boolean(el));
    if (elements.length === 0) return;

    const observer = new IntersectionObserver(
      (entries) => {
        const visible = entries
          .filter((e) => e.isIntersecting)
          .sort((a, b) => b.intersectionRatio - a.intersectionRatio);
        if (visible[0]?.target?.id) setActive(visible[0].target.id);
      },
      { rootMargin: '-20% 0px -55% 0px', threshold: [0.15, 0.35, 0.6] },
    );

    elements.forEach((el) => observer.observe(el));
    return () => observer.disconnect();
  }, []);

  return (
    <nav
      className="section-nav observatory-scroll -mx-1 flex gap-1 overflow-x-auto px-1 pb-0.5 sm:flex-wrap sm:overflow-visible"
      aria-label="Server sections"
    >
      {SECTIONS.map(({ id, label }) => {
        const isActive = active === id;
        return (
          <button
            key={id}
            type="button"
            aria-current={isActive ? 'true' : undefined}
            className={
              isActive
                ? 'section-nav-item section-nav-item-active'
                : 'section-nav-item'
            }
            style={{ flexShrink: 0 }}
            onClick={() => {
              const el = document.getElementById(id);
              if (!el) return;
              window.history.replaceState(null, '', `#${id}`);
              el.scrollIntoView({ behavior: 'smooth', block: 'start' });
              setActive(id);
            }}
          >
            {label}
          </button>
        );
      })}
    </nav>
  );
}
