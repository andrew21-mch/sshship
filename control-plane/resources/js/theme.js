/**
 * Light / dark / system theme for the dashboard (and shared layouts).
 * Preference key: localStorage sshship-theme; optional user.ui_theme on server.
 */
const STORAGE_KEY = 'sshship-theme';
const THEMES = ['light', 'dark', 'system'];

function normalizeTheme(value) {
    const v = String(value || '').toLowerCase();
    return THEMES.includes(v) ? v : 'system';
}

function systemTheme() {
    return window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
}

export function getThemePreference() {
    const fromDom = document.documentElement.getAttribute('data-user-theme');
    if (fromDom) return normalizeTheme(fromDom);
    try {
        const stored = localStorage.getItem(STORAGE_KEY);
        if (stored) return normalizeTheme(stored);
    } catch (_) {
        // ignore
    }
    return 'system';
}

export function resolveTheme(preference = getThemePreference()) {
    const pref = normalizeTheme(preference);
    return pref === 'system' ? systemTheme() : pref;
}

export function applyTheme(preference) {
    const pref = normalizeTheme(preference);
    const resolved = resolveTheme(pref);
    const root = document.documentElement;
    root.setAttribute('data-theme', resolved);
    root.setAttribute('data-theme-pref', pref);
    root.setAttribute('data-user-theme', pref);
    root.style.colorScheme = resolved;
    try {
        localStorage.setItem(STORAGE_KEY, pref);
    } catch (_) {
        // ignore
    }
    document.querySelectorAll('[data-theme-label]').forEach((el) => {
        el.textContent = pref === 'system' ? `System (${resolved})` : pref.charAt(0).toUpperCase() + pref.slice(1);
    });
    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
        btn.setAttribute('aria-label', `Theme: ${pref}. Click to change.`);
        btn.dataset.themeCurrent = pref;
    });
    return { preference: pref, resolved };
}

export function cycleTheme() {
    const current = getThemePreference();
    const idx = THEMES.indexOf(current);
    const next = THEMES[(idx + 1) % THEMES.length];
    return applyTheme(next);
}

async function persistTheme(preference) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const url = document.querySelector('meta[name="theme-save-url"]')?.content;
    if (!csrf || !url) return;

    try {
        await fetch(url, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ ui_theme: preference }),
        });
    } catch (_) {
        // non-fatal
    }
}

export function initThemeControls() {
    applyTheme(getThemePreference());

    document.addEventListener('click', (event) => {
        const btn = event.target instanceof Element ? event.target.closest('[data-theme-toggle]') : null;
        if (!btn) return;
        event.preventDefault();
        const { preference } = cycleTheme();
        persistTheme(preference);
    });

    const mq = window.matchMedia('(prefers-color-scheme: light)');
    const onChange = () => {
        if (getThemePreference() === 'system') applyTheme('system');
    };
    if (typeof mq.addEventListener === 'function') {
        mq.addEventListener('change', onChange);
    } else if (typeof mq.addListener === 'function') {
        mq.addListener(onChange);
    }
}

window.sshshipTheme = {
    getThemePreference,
    resolveTheme,
    applyTheme,
    cycleTheme,
};
