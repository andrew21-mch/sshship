/**
 * Browser / phone push notifications for alerts.
 *
 * Markup hooks:
 *   [data-push-card]    full settings card (Alert delivery page)
 *   [data-push-banner]  small "get alerts on this device" prompt (dashboard / servers)
 */

const BANNER_DISMISS_KEY = 'sshship.pushBanner.dismissedAt';
const BANNER_SNOOZE_MS = 14 * 24 * 3600 * 1000;

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

async function api(url, method = 'GET', body = null) {
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf(),
            ...(body ? { 'Content-Type': 'application/json' } : {}),
        },
        body: body ? JSON.stringify(body) : null,
    });
    let data = {};
    try {
        data = await res.json();
    } catch (e) {
        data = {};
    }
    if (!res.ok) {
        const err = new Error(data.message || `Request failed (${res.status})`);
        err.data = data;
        throw err;
    }

    return data;
}

function toast(message, variant = 'info') {
    if (typeof window.showToast === 'function') window.showToast(message, { variant });
}

function isIos() {
    return /iPad|iPhone|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

function isStandalone() {
    return window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

function supported() {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext;
}

/** What this device can do right now. */
function deviceStatus() {
    if (isIos() && !isStandalone()) return 'ios-install';
    if (!supported()) return window.isSecureContext ? 'unsupported' : 'insecure';
    if (Notification.permission === 'denied') return 'blocked';

    return 'ready';
}

function urlBase64ToUint8Array(base64) {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
    const out = new Uint8Array(raw.length);
    for (let i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);

    return out;
}

let registrationPromise = null;
function registration() {
    if (!registrationPromise) {
        registrationPromise = navigator.serviceWorker.register('/sw.js', { scope: '/' })
            .then(() => navigator.serviceWorker.ready);
    }

    return registrationPromise;
}

async function currentSubscription() {
    if (!supported()) return null;
    const reg = await registration();

    return reg.pushManager.getSubscription();
}

async function subscribe(urls, publicKey) {
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
        throw new Error(permission === 'denied'
            ? 'Notifications are blocked for this site. Allow them in your browser settings, then try again.'
            : 'Notifications were not allowed.');
    }

    const reg = await registration();
    const key = urlBase64ToUint8Array(publicKey);
    let sub = await reg.pushManager.getSubscription();

    // Server keys changed (e.g. APP_KEY rotated): drop the stale subscription.
    if (sub && sub.options?.applicationServerKey) {
        const existing = new Uint8Array(sub.options.applicationServerKey);
        if (existing.length !== key.length || existing.some((b, i) => b !== key[i])) {
            await sub.unsubscribe();
            sub = null;
        }
    }

    if (!sub) {
        sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
    }

    return api(urls.subscribe, 'POST', sub.toJSON());
}

async function unsubscribe(urls) {
    const sub = await currentSubscription();
    if (!sub) return api(urls.show);
    const endpoint = sub.endpoint;
    await sub.unsubscribe().catch(() => {});

    return api(urls.unsubscribe, 'POST', { endpoint });
}

function urlsFrom(el) {
    return {
        show: el.dataset.pushShowUrl,
        subscribe: el.dataset.pushSubscribeUrl,
        unsubscribe: el.dataset.pushUnsubscribeUrl,
        preferences: el.dataset.pushPreferencesUrl,
        test: el.dataset.pushTestUrl,
        devices: el.dataset.pushDevicesUrl, // ends with /devices
    };
}

async function loadState(urls) {
    const sub = await currentSubscription().catch(() => null);
    const q = sub ? `?endpoint=${encodeURIComponent(sub.endpoint)}` : '';
    const state = await api(urls.show + q);
    state.thisDevice = Boolean(sub && state.devices?.some((d) => d.current));

    return state;
}

/* ------------------------------------------------------------------ settings card */

function initCard(card) {
    const urls = urlsFrom(card);
    const $ = (sel) => card.querySelector(sel);
    const panels = card.querySelectorAll('[data-push-state]');
    const deviceList = $('[data-push-devices]');
    const deviceEmpty = $('[data-push-devices-empty]');
    let state = null;

    function show(name) {
        panels.forEach((p) => p.classList.toggle('hidden', p.dataset.pushState !== name));
    }

    function busy(btn, on, label) {
        if (!btn) return;
        if (on) {
            btn.dataset.label = btn.textContent;
            btn.textContent = label;
            btn.disabled = true;
        } else {
            btn.textContent = btn.dataset.label || btn.textContent;
            btn.disabled = false;
        }
    }

    function renderDevices() {
        const devices = state?.devices || [];
        deviceList.innerHTML = '';
        deviceEmpty.classList.toggle('hidden', devices.length > 0);
        devices.forEach((d) => {
            const li = document.createElement('li');
            li.className = 'flex items-center justify-between gap-3 py-2.5';
            const left = document.createElement('div');
            left.className = 'min-w-0';
            const name = document.createElement('p');
            name.className = 'text-xs font-medium text-slate-200 truncate';
            name.textContent = d.label + (d.current ? ' · this device' : '');
            const meta = document.createElement('p');
            meta.className = 'text-[11px] text-slate-500';
            meta.textContent = d.last_success_human ? `Last alert ${d.last_success_human}` : `Added ${d.added_human || 'recently'}`;
            left.append(name, meta);
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'shrink-0 rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] text-slate-400 hover:border-red-500/50 hover:text-red-300 transition-colors';
            rm.textContent = 'Remove';
            rm.addEventListener('click', async () => {
                busy(rm, true, 'Removing…');
                try {
                    if (d.current) {
                        await unsubscribe(urls);
                    } else {
                        await api(`${urls.devices}/${d.id}`, 'DELETE');
                    }
                    await refresh();
                } catch (e) {
                    toast(e.message, 'error');
                    busy(rm, false);
                }
            });
            li.append(left, rm);
            deviceList.appendChild(li);
        });
    }

    function renderPrefs() {
        const min = state?.min_severity || 'critical';
        card.querySelectorAll('input[name="push_min_severity"]').forEach((r) => { r.checked = r.value === min; });
        const rec = $('input[name="push_recoveries"]');
        if (rec) rec.checked = Boolean(state?.recoveries);
        $('[data-push-prefs]')?.classList.toggle('opacity-60', !state?.devices?.length);
    }

    async function refresh() {
        try {
            state = await loadState(urls);
        } catch (e) {
            state = { available: false, devices: [] };
        }

        if (!state.available) {
            show('off');
        } else {
            const status = deviceStatus();
            if (status !== 'ready') {
                show(status);
            } else {
                show(state.thisDevice ? 'on' : 'ask');
            }
        }
        renderDevices();
        renderPrefs();
    }

    $('[data-push-enable]')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        busy(btn, true, 'Asking your browser…');
        try {
            state = await subscribe(urls, state.public_key);
            toast('Done — this device will get critical alerts.', 'success');
            await refresh();
            api(urls.test, 'POST').catch(() => {});
        } catch (e) {
            toast(e.message, 'error');
            await refresh();
        } finally {
            busy(btn, false);
        }
    });

    $('[data-push-disable]')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        busy(btn, true, 'Turning off…');
        try {
            await unsubscribe(urls);
            toast('This device will no longer get alerts.', 'info');
            await refresh();
        } catch (e) {
            toast(e.message, 'error');
        } finally {
            busy(btn, false);
        }
    });

    $('[data-push-test]')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        busy(btn, true, 'Sending…');
        try {
            const res = await api(urls.test, 'POST');
            toast(res.status || 'Test sent.', 'success');
            setTimeout(refresh, 1500);
        } catch (e) {
            toast(e.message, 'error');
        } finally {
            busy(btn, false);
        }
    });

    card.querySelectorAll('input[name="push_min_severity"], input[name="push_recoveries"]').forEach((input) => {
        input.addEventListener('change', async () => {
            const min = card.querySelector('input[name="push_min_severity"]:checked')?.value || 'critical';
            const recoveries = Boolean(card.querySelector('input[name="push_recoveries"]')?.checked);
            try {
                state = { ...state, ...(await api(urls.preferences, 'PUT', { min_severity: min, recoveries })) };
                toast('Saved.', 'success');
            } catch (e) {
                toast(e.message, 'error');
            }
        });
    });

    state = null;
    refresh();
}

/* ------------------------------------------------------------------ prompt banner */

async function initBanner(banner) {
    const urls = urlsFrom(banner);
    try {
        const dismissed = Number(localStorage.getItem(BANNER_DISMISS_KEY) || 0);
        if (dismissed && Date.now() - dismissed < BANNER_SNOOZE_MS) return;
    } catch (e) { /* storage blocked: still show */ }

    const status = deviceStatus();
    if (status === 'unsupported' || status === 'insecure' || status === 'blocked') return;

    let state;
    try {
        state = await loadState(urls);
    } catch (e) {
        return;
    }
    if (!state.available || state.thisDevice) return;

    banner.querySelectorAll('[data-push-banner-ios]').forEach((el) => el.classList.toggle('hidden', status !== 'ios-install'));
    banner.querySelectorAll('[data-push-banner-ask]').forEach((el) => el.classList.toggle('hidden', status === 'ios-install'));
    banner.classList.remove('hidden');

    banner.querySelector('[data-push-banner-dismiss]')?.addEventListener('click', () => {
        try { localStorage.setItem(BANNER_DISMISS_KEY, String(Date.now())); } catch (e) { /* ignore */ }
        banner.remove();
    });

    banner.querySelector('[data-push-enable]')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        btn.disabled = true;
        btn.textContent = 'Asking your browser…';
        try {
            await subscribe(urls, state.public_key);
            toast('Done — this device will get critical alerts.', 'success');
            banner.remove();
            api(urls.test, 'POST').catch(() => {});
        } catch (e) {
            toast(e.message, 'error');
            btn.disabled = false;
            btn.textContent = 'Turn on alerts';
        }
    });
}

export function initPushNotifications() {
    document.querySelectorAll('[data-push-card]').forEach(initCard);
    document.querySelectorAll('[data-push-banner]').forEach(initBanner);
}
