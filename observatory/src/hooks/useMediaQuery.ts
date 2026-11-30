import { useSyncExternalStore } from 'react';

/** Subscribe to a CSS media query (e.g. `(min-width: 1024px)`). */
export function useMediaQuery(query: string): boolean {
  return useSyncExternalStore(
    (onChange) => {
      if (typeof window === 'undefined' || !window.matchMedia) return () => {};
      const mql = window.matchMedia(query);
      mql.addEventListener('change', onChange);
      return () => mql.removeEventListener('change', onChange);
    },
    () => (typeof window !== 'undefined' && window.matchMedia ? window.matchMedia(query).matches : false),
    () => false,
  );
}

/** True below Tailwind's `sm` breakpoint (phones). */
export function useIsPhone(): boolean {
  return useMediaQuery('(max-width: 639.98px)');
}
