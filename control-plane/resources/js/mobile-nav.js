/**
 * Off-canvas sidebar below the lg breakpoint.
 * [data-mobile-nav-open] opens, [data-mobile-nav-close] / backdrop / Esc / link tap closes.
 */
export function initMobileNav() {
    const sidebar = document.getElementById('app-sidebar');
    const backdrop = document.getElementById('app-sidebar-backdrop');
    if (!sidebar || !backdrop) return;

    const openers = document.querySelectorAll('[data-mobile-nav-open]');
    const desktop = window.matchMedia('(min-width: 1024px)');

    function setOpen(open) {
        sidebar.classList.toggle('-translate-x-full', !open);
        backdrop.classList.toggle('hidden', !open);
        document.documentElement.classList.toggle('overflow-hidden', open);
        openers.forEach((b) => b.setAttribute('aria-expanded', open ? 'true' : 'false'));
        if (open) sidebar.querySelector('a, button')?.focus({ preventScroll: true });
    }

    openers.forEach((b) => b.addEventListener('click', () => setOpen(true)));
    document.querySelectorAll('[data-mobile-nav-close]').forEach((b) => b.addEventListener('click', () => setOpen(false)));
    backdrop.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !backdrop.classList.contains('hidden')) setOpen(false);
    });
    sidebar.addEventListener('click', (e) => {
        if (!desktop.matches && e.target.closest('a[href]')) setOpen(false);
    });
    desktop.addEventListener('change', (e) => {
        if (e.matches) {
            backdrop.classList.add('hidden');
            document.documentElement.classList.remove('overflow-hidden');
        }
    });
}
