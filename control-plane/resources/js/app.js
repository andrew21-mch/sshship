import '../css/app.css';
import './bootstrap';
import { initThemeControls } from './theme';
import { initPushNotifications } from './push';
import { initMobileNav } from './mobile-nav';

const TOAST_DEFAULT_DURATION = 4200;

function ensureToastHost() {
    let host = document.getElementById('sshship-toast-host');
    if (!host) {
        host = document.createElement('div');
        host.id = 'sshship-toast-host';
        host.className = 'sshship-toast-host';
        host.setAttribute('aria-live', 'polite');
        document.body.appendChild(host);
    }

    return host;
}

window.showToast = function showToast(message, options = {}) {
    if (!message) return null;

    const variant = options.variant || 'info';
    const duration = options.duration === undefined ? TOAST_DEFAULT_DURATION : options.duration;
    const host = ensureToastHost();
    const el = document.createElement('div');
    el.className = `sshship-toast sshship-toast--${variant}`;
    el.setAttribute('role', 'status');
    el.textContent = message;
    host.appendChild(el);

    requestAnimationFrame(() => {
        el.classList.add('sshship-toast--visible');
    });

    if (duration > 0) {
        setTimeout(() => {
            el.classList.remove('sshship-toast--visible');
            setTimeout(() => el.remove(), 220);
        }, duration);
    }

    return el;
};

function toast(message, variant = 'info') {
    if (typeof window.showToast === 'function') {
        window.showToast(message, { variant });
    } else {
        // Fallback if layout omitted the partial (should not happen in app UI)
        console.warn(message);
    }
}

// Navigation feedback: a thin top progress bar appears instantly; the full-screen overlay only
// shows if the next page is genuinely slow, so fast navigations never flash a blocking spinner.
let overlayTimer = null;

function progressBar() {
    let bar = document.getElementById('nav-progress');
    if (!bar) {
        bar = document.createElement('div');
        bar.id = 'nav-progress';
        bar.setAttribute('aria-hidden', 'true');
        bar.style.cssText = 'position:fixed;top:0;left:0;height:2px;width:0;z-index:10000;'
            + 'background:linear-gradient(90deg,#34d399,#38bdf8);box-shadow:0 0 8px rgba(56,189,248,.6);'
            + 'transition:width 8s cubic-bezier(.1,.7,.1,1),opacity .2s;opacity:0;pointer-events:none';
        document.body.appendChild(bar);
    }
    return bar;
}

function showGlobalLoader() {
    const bar = progressBar();
    bar.style.transition = 'none';
    bar.style.width = '0';
    bar.style.opacity = '1';
    // Next frame: animate towards 90% while the server responds.
    requestAnimationFrame(() => requestAnimationFrame(() => {
        bar.style.transition = 'width 8s cubic-bezier(.1,.7,.1,1),opacity .2s';
        bar.style.width = '90%';
    }));
    clearTimeout(overlayTimer);
    overlayTimer = setTimeout(() => {
        document.getElementById('global-loader')?.classList.remove('hidden');
    }, 1500);
}

function hideGlobalLoader() {
    clearTimeout(overlayTimer);
    document.getElementById('global-loader')?.classList.add('hidden');
    const bar = document.getElementById('nav-progress');
    if (bar) {
        bar.style.opacity = '0';
        bar.style.width = '0';
    }
}

function getNotificationUi() {
    const wrapper = document.getElementById('notif-wrapper');
    if (!wrapper) return null;

    return {
        wrapper,
        panel: document.getElementById('notif-panel'),
        badge: document.getElementById('notif-badge'),
        list: document.getElementById('notif-list'),
        csrf: document.querySelector('meta[name=csrf-token]')?.content || '',
        feedUrl: wrapper.dataset.notifFeedUrl || '',
        readBaseUrl: wrapper.dataset.notifReadUrl || '',
        readAllUrl: wrapper.dataset.notifReadAllUrl || '',
    };
}

function closeNotifPanel() {
    getNotificationUi()?.panel?.classList.add('hidden');
}

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeNotifPanel();
});

function toggleNotifPanel() {
    const ui = getNotificationUi();
    if (!ui?.panel) return;
    ui.panel.classList.toggle('hidden');
}

function notificationIcon(type) {
    const icon = document.createElement('span');
    const color =
        type === 'deploy.success'
            ? 'bg-emerald-400'
            : type === 'deploy.failed'
              ? 'bg-red-400'
              : type === 'alert'
                ? 'bg-amber-400'
                : 'bg-slate-500';

    icon.className = `mt-1.5 h-2 w-2 shrink-0 rounded-full ${color}`;

    return icon;
}

function buildNotificationItem(notification) {
    const li = document.createElement('li');
    const button = document.createElement('button');
    button.type = 'button';
    button.className = `flex w-full cursor-pointer items-start gap-2.5 px-4 py-3 text-left hover:bg-slate-800/40 transition-colors ${notification.read ? 'opacity-60' : ''}`;
    button.dataset.notifMarkRead = String(notification.id);

    if (notification.link) {
        button.dataset.notifLink = notification.link;
    }

    const textWrap = document.createElement('div');
    textWrap.className = 'min-w-0 flex-1';

    const title = document.createElement('p');
    title.className = 'truncate text-xs font-medium text-slate-200';
    title.textContent = notification.title || 'Notification';
    textWrap.appendChild(title);

    if (notification.body) {
        const body = document.createElement('p');
        body.className = 'mt-0.5 line-clamp-2 text-[11px] text-slate-500';
        body.textContent = notification.body;
        textWrap.appendChild(body);
    }

    const time = document.createElement('p');
    time.className = 'mt-1 text-[10px] text-slate-600';
    time.textContent = notification.time || '';
    textWrap.appendChild(time);

    button.append(notificationIcon(notification.type), textWrap);
    li.appendChild(button);

    return li;
}

function renderNotifications(data) {
    const ui = getNotificationUi();
    if (!ui?.badge || !ui.list) return;

    if (data.unread > 0) {
        ui.badge.textContent = data.unread > 99 ? '99+' : String(data.unread);
        ui.badge.classList.remove('hidden');
        ui.badge.classList.add('inline-flex');
    } else {
        ui.badge.classList.add('hidden');
        ui.badge.classList.remove('inline-flex');
    }

    ui.list.replaceChildren();

    if (!Array.isArray(data.notifications) || data.notifications.length === 0) {
        const empty = document.createElement('li');
        empty.className = 'px-4 py-6 text-center text-xs text-slate-500';
        empty.textContent = 'No notifications yet.';
        ui.list.appendChild(empty);
        return;
    }

    data.notifications.forEach((notification) => {
        ui.list.appendChild(buildNotificationItem(notification));
    });
}

async function markRead(id, link = '') {
    const ui = getNotificationUi();
    if (!ui?.readBaseUrl) return;

    await fetch(`${ui.readBaseUrl}/${id}/read`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': ui.csrf },
    });

    if (link) {
        window.location.href = link;
        return;
    }

    // No link: keep the panel open and just show the item as read.
    document.querySelector(`[data-notif-mark-read="${CSS.escape(String(id))}"]`)?.classList.add('opacity-60');
    pollNotifications();
}

async function markAllRead() {
    const ui = getNotificationUi();
    if (!ui?.readAllUrl) return;

    await fetch(ui.readAllUrl, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': ui.csrf },
    });

    document.querySelectorAll('[data-notif-mark-read]').forEach((button) => {
        button.classList.add('opacity-60');
    });

    if (ui.badge) {
        ui.badge.classList.add('hidden');
        ui.badge.classList.remove('inline-flex');
    }
}

async function pollNotifications() {
    const ui = getNotificationUi();
    if (!ui?.feedUrl) return;

    try {
        const res = await fetch(ui.feedUrl, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        });

        if (res.ok) {
            renderNotifications(await res.json());
        }
    } catch (_) {
        // ignore transient notification polling failures
    }
}

function applyBillingMode(scope, mode) {
    if (!scope) return;

    const yearly = mode === 'yearly';
    scope.querySelectorAll('.monthly-price, .monthly-link').forEach((el) => el.classList.toggle('hidden', yearly));
    scope.querySelectorAll('.yearly-price, .yearly-note, .yearly-link').forEach((el) => el.classList.toggle('hidden', !yearly));

    const monthlyBtn = scope.querySelector('[data-billing-mode="monthly"]');
    const yearlyBtn = scope.querySelector('[data-billing-mode="yearly"]');

    monthlyBtn?.classList.toggle('text-slate-50', !yearly);
    monthlyBtn?.classList.toggle('text-slate-500', yearly);

    yearlyBtn?.classList.toggle('text-slate-50', yearly);
    yearlyBtn?.classList.toggle('text-slate-500', !yearly);

    const planCodes = (scope.dataset.billingPlanCodes || '')
        .split(',')
        .map((code) => code.trim())
        .filter(Boolean);

    planCodes.forEach((planCode) => {
        scope.querySelectorAll(`.${planCode}-monthly-btn`).forEach((el) => el.classList.toggle('hidden', yearly));
        scope.querySelectorAll(`.${planCode}-yearly-btn`).forEach((el) => el.classList.toggle('hidden', !yearly));
    });

    scope.dataset.billingCurrentMode = mode;
}

function initBillingScopes() {
    document.querySelectorAll('[data-billing-scope]').forEach((scope) => {
        applyBillingMode(scope, scope.dataset.billingDefaultMode || 'monthly');
    });
}

function syncCheckoutPaymentMethod() {
    const checkout = document.querySelector('[data-billing-checkout]');
    if (!checkout) return;

    const phoneWrap = checkout.querySelector('[data-mobile-wallet-fields]');
    if (!phoneWrap) return;

    const selected = checkout.querySelector('input[name="gateway"]:checked');
    const acceptsPhone = selected?.dataset.acceptsPhone === '1';
    const needsPhone = selected?.dataset.needsPhone === '1';
    phoneWrap.style.display = acceptsPhone ? '' : 'none';
    const input = phoneWrap.querySelector('input');
    if (input) input.required = needsPhone;
}

function syncUptimeTypeFields() {
    const typeSelect = document.getElementById('uptime-type');
    if (!typeSelect) return;

    const httpFields = document.getElementById('uptime-http-fields');
    const tcpFields = document.getElementById('uptime-tcp-fields');
    const isHttp = typeSelect.value === 'http';
    httpFields?.classList.toggle('hidden', !isHttp);
    tcpFields?.classList.toggle('hidden', isHttp);
}

function updateDeploymentStatusBadge(status) {
    const statusBadge = document.getElementById('status-badge');
    if (!statusBadge || !status) return;

    const colours = {
        running: 'border-sky-500/40 bg-sky-500/10 text-sky-300',
        queued: 'border-slate-600/40 bg-slate-700/20 text-slate-300',
        success: 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300',
        failed: 'border-red-500/40 bg-red-500/10 text-red-300',
    };

    statusBadge.className = `inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-medium ${colours[status] || colours.queued}`;

    let dot = statusBadge.querySelector('[data-status-dot]');
    if (!dot && status === 'running') {
        dot = document.createElement('span');
        dot.dataset.statusDot = 'true';
        statusBadge.prepend(dot);
    }

    if (dot) {
        if (status === 'running') {
            dot.className = 'h-1.5 w-1.5 rounded-full bg-sky-400 animate-pulse';
        } else {
            dot.remove();
        }
    }

    const label = statusBadge.querySelector('span:last-child');
    if (label) {
        label.textContent = status.charAt(0).toUpperCase() + status.slice(1);
    }
}

async function detectLocalPricing() {
    const pricingPage = document.querySelector('[data-pricing-page]');
    if (!pricingPage) return;

    const regions = {
        USD: { flag: '\u{1F1FA}\u{1F1F8}', currency: 'USD', note: 'Prices shown in USD.' },
        EUR: { flag: '\u{1F1EA}\u{1F1FA}', currency: 'EUR', note: 'Prices shown in USD · charged in EUR at checkout.' },
        GBP: { flag: '\u{1F1EC}\u{1F1E7}', currency: 'GBP', note: 'Prices shown in USD · charged in GBP at checkout.' },
        PPP: { flag: '\u{1F30D}', currency: 'local', note: 'Prices shown in USD · pay in your local currency (Mobile Money or local cards) at checkout.' },
    };

    const countryTier = {
        DE: 'EUR', FR: 'EUR', IT: 'EUR', ES: 'EUR', NL: 'EUR', PT: 'EUR', BE: 'EUR', AT: 'EUR', FI: 'EUR',
        GR: 'EUR', IE: 'EUR', SK: 'EUR', SI: 'EUR', EE: 'EUR', LV: 'EUR', LT: 'EUR', LU: 'EUR', MT: 'EUR', CY: 'EUR',
        GB: 'GBP',
        US: 'USD', CA: 'USD', AU: 'USD', NZ: 'USD', SG: 'USD', HK: 'USD', JP: 'USD', KR: 'USD', CH: 'USD', SE: 'USD', NO: 'USD', DK: 'USD',
        NG: 'PPP', GH: 'PPP', KE: 'PPP', TZ: 'PPP', UG: 'PPP', ET: 'PPP', SN: 'PPP', CI: 'PPP', CM: 'PPP', RW: 'PPP', ZA: 'PPP',
        IN: 'PPP', PK: 'PPP', BD: 'PPP', LK: 'PPP', NP: 'PPP', PH: 'PPP', ID: 'PPP', VN: 'PPP', TH: 'PPP', MY: 'PPP', MM: 'PPP',
        BR: 'PPP', MX: 'PPP', AR: 'PPP', CO: 'PPP', PE: 'PPP', EC: 'PPP', VE: 'PPP', UY: 'PPP', PY: 'PPP', BO: 'PPP',
        EG: 'PPP', MA: 'PPP', DZ: 'PPP', TN: 'PPP', LY: 'PPP', SD: 'PPP',
        UA: 'PPP', PL: 'PPP', RO: 'PPP', HU: 'PPP', BG: 'PPP', HR: 'PPP', RS: 'PPP', BA: 'PPP', MK: 'PPP', MD: 'PPP', GE: 'PPP', AM: 'PPP',
        TR: 'PPP',
    };

    try {
        const response = await fetch('https://ip-api.com/json/?fields=countryCode', { signal: AbortSignal.timeout(3000) });
        if (!response.ok) return;

        const { countryCode } = await response.json();
        if (!countryCode) return;

        const tier = countryTier[countryCode] ?? 'PPP';
        const info = regions[tier];
        const badge = document.getElementById('currency-badge');
        if (badge) {
            badge.textContent = `Prices in ${info.currency.toUpperCase()}`;
        }

        if (tier !== 'USD') {
            const bar = document.getElementById('local-pricing-bar');
            const flag = document.getElementById('local-flag');
            const message = document.getElementById('local-msg');
            if (bar && flag && message) {
                flag.textContent = info.flag;
                message.textContent = info.note;
                bar.classList.remove('hidden');
                bar.classList.add('flex');
            }
        }
    } catch (_) {
        // ignore network / VPN / blocked lookup issues
    }
}

window.addEventListener('pageshow', hideGlobalLoader);
window.addEventListener('pagehide', hideGlobalLoader);
setTimeout(hideGlobalLoader, 12000);

document.addEventListener('DOMContentLoaded', () => {
    initMobileNav();
    initPushNotifications();

    const axios = window.axios;
    initThemeControls();

    document.addEventListener(
        'submit',
        (event) => {
            try {
                const form = event.target;
                const confirmMessage = form instanceof HTMLFormElement ? form.getAttribute('data-confirm-message') : null;
                if (confirmMessage && !window.confirm(confirmMessage)) {
                    event.preventDefault();
                    return;
                }
                if (form && typeof form.checkValidity === 'function' && !form.checkValidity()) return;
            } catch (_) {
                return;
            }

            showGlobalLoader();
        },
        true
    );

    document.addEventListener('change', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) return;

        if (target.matches('select[data-auto-submit-select]')) {
            target.closest('form')?.submit();
            return;
        }

        if (target.matches('input[name="gateway"]')) {
            syncCheckoutPaymentMethod();
            return;
        }

        if (target.id === 'uptime-type') {
            syncUptimeTypeFields();
        }
    });

    // Delegated click handler for interactive elements
    document.addEventListener('click', async (event) => {
        const target = event.target;
        if (!(target instanceof Element)) return;
        const notifToggle = target.closest('[data-notif-toggle]');
        if (notifToggle) {
            event.preventDefault();
            toggleNotifPanel();
            return;
        }

        const notifMarkAll = target.closest('[data-notif-mark-all]');
        if (notifMarkAll) {
            event.preventDefault();
            await markAllRead();
            return;
        }

        const notifMarkRead = target.closest('[data-notif-mark-read]');
        if (notifMarkRead) {
            event.preventDefault();
            await markRead(notifMarkRead.dataset.notifMarkRead, notifMarkRead.dataset.notifLink || '');
            return;
        }

        const notifWrapper = document.getElementById('notif-wrapper');
        if (notifWrapper && !notifWrapper.contains(target)) {
            closeNotifPanel();
        }

        const billingModeBtn = target.closest('[data-billing-mode]');
        if (billingModeBtn) {
            event.preventDefault();
            applyBillingMode(billingModeBtn.closest('[data-billing-scope]'), billingModeBtn.dataset.billingMode || 'monthly');
            return;
        }

        const localPricingDismiss = target.closest('[data-dismiss-local-pricing]');
        if (localPricingDismiss) {
            event.preventDefault();
            document.getElementById('local-pricing-bar')?.classList.add('hidden');
            return;
        }

        const snippetCopy = target.closest('[data-copy-snippet]');
        if (snippetCopy) {
            event.preventDefault();
            const body = snippetCopy.closest('[data-docs-snippet]')?.querySelector('[data-snippet-body]');
            const text = (body?.innerText || '')
                .replace(/\u00a0/g, '')
                .replace(/[ \t]+\n/g, '\n')
                .replace(/\n{3,}/g, '\n\n')
                .trim();
            if (!text) return;
            const mark = (label) => {
                snippetCopy.textContent = label;
                window.setTimeout(() => {
                    snippetCopy.textContent = 'Copy';
                }, 1600);
            };
            const fallbackCopy = () => {
                const area = document.createElement('textarea');
                area.value = text + '\n';
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.left = '-9999px';
                document.body.appendChild(area);
                area.select();
                const ok = document.execCommand('copy');
                area.remove();
                return ok;
            };
            const finish = (ok) => mark(ok ? 'Copied' : 'Failed');
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text + '\n').then(
                    () => finish(true),
                    () => finish(fallbackCopy())
                );
            } else {
                finish(fallbackCopy());
            }
            return;
        }

        const copyTokenBtn = target.closest('[data-copy-token]');
        if (copyTokenBtn) {
            event.preventDefault();
            const token = document.getElementById('new-token-val')?.textContent?.trim();
            if (!token) return;
            if (!navigator.clipboard) {
                toast('Clipboard not available in this browser.', 'error');
                return;
            }

            navigator.clipboard.writeText(token).then(
                () => toast('Token copied to clipboard.', 'success'),
                () => toast('Could not copy token.', 'error')
            );
            return;
        }

        const rollbackBtn = target.closest('[data-deployment-rollback-url]');
        if (rollbackBtn) {
            event.preventDefault();
            const rollbackUrl = rollbackBtn.dataset.deploymentRollbackUrl;
            const deploymentId = rollbackBtn.dataset.deploymentId || '';
            if (!rollbackUrl) return;
            if (!window.confirm(`Roll back to deployment #${deploymentId}? This will start a new deployment checked out at that SHA.`)) return;

            const originalText = rollbackBtn.textContent.trim();
            rollbackBtn.disabled = true;
            rollbackBtn.textContent = 'Queuing rollback…';

            try {
                const response = await fetch(rollbackUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                        Accept: 'application/json',
                    },
                });
                const data = await response.json();

                if (response.ok) {
                    toast(`Rollback queued as deployment #${data.id}.`, 'success');
                    setTimeout(() => {
                        window.location.href = data.view_url;
                    }, 800);
                } else {
                    toast(data.error || 'Rollback failed.', 'error');
                }
            } catch {
                toast('Rollback failed.', 'error');
            } finally {
                rollbackBtn.disabled = false;
                rollbackBtn.textContent = originalText;
            }

            return;
        }

        // ── SSH test buttons (servers index) ──────────────────────────────
        const sshBtn = target.closest('[data-test-ssh]');
        if (sshBtn) {
            if (!axios) return;
            event.preventDefault();
            const id = sshBtn.getAttribute('data-test-ssh');
            if (!id) return;
            const origText = sshBtn.textContent;
            sshBtn.disabled = true;
            sshBtn.textContent = 'Testing…';
            try {
                const res = await axios.post(`/servers/${id}/test-ssh`);
                const data = res.data || {};
                if (data.ok) {
                    toast('SSH connection successful.', 'success');
                } else {
                    toast(`SSH failed: ${data.message || 'Unknown error'}`, 'error');
                }
            } catch (err) {
                const msg = err?.response?.data?.message || err?.response?.data || err?.message || 'Unknown error';
                toast(`SSH failed: ${msg}`, 'error');
            } finally {
                sshBtn.disabled = false;
                sshBtn.textContent = origText;
            }
            return;
        }

        // ── Deploy now buttons (project show, topbar) ─────────────────────
        const deployBtn = target.closest('[data-deploy-project]');
        if (deployBtn) {
            if (!axios) return;
            event.preventDefault();
            const projectId = deployBtn.getAttribute('data-deploy-project');
            if (!projectId) return;
            const origText = deployBtn.textContent.trim();
            deployBtn.disabled = true;
            deployBtn.textContent = 'Checking…';
            try {
                let createDeployPath = true;
                try {
                    const check = await axios.get(`/projects/${projectId}/deploy-path-check`);
                    const st = check.data?.state;
                    const path = check.data?.path || 'deploy path';
                    if (st === 'no_server') {
                        toast(check.data?.message || 'No server attached to this project.', 'error');
                        return;
                    }
                    if (st === 'not_directory') {
                        toast(`${path} exists on the server but is not a directory. Fix the path in project settings.`, 'error');
                        return;
                    }
                    if (st === 'error') {
                        toast(check.data?.message || 'Could not check deploy path on the server.', 'error');
                        return;
                    }
                    if (st === 'missing') {
                        const ok = window.confirm(
                            `Deploy directory does not exist yet:\n${path}\n\nCreate it on the server (mkdir -p) and continue with deploy?`
                        );
                        if (!ok) {
                            return;
                        }
                        createDeployPath = true;
                    } else if (st === 'exists') {
                        createDeployPath = false;
                    }
                    // unchecked: leave createDeployPath true (same as legacy behaviour)
                } catch {
                    // If check fails (executor down, etc.), queue deploy with permissive default
                    createDeployPath = true;
                }

                deployBtn.textContent = 'Queuing…';
                const res = await axios.post(`/projects/${projectId}/deploy`, {
                    create_deploy_path: createDeployPath,
                });
                const data = res.data || {};
                toast(`Deployment #${data.id ?? '?'} queued.`, 'success');
                setTimeout(() => window.location.reload(), 500);
            } catch {
                toast('Failed to queue deployment. Is the queue worker running?', 'error');
            } finally {
                deployBtn.disabled = false;
                deployBtn.textContent = origText;
            }
            return;
        }

        // ── Copy CI workflow YAML (project show) ──────────────────────────
        const ciCopy = target.closest('[data-copy-ci-yaml]');
        if (ciCopy) {
            event.preventDefault();
            const pre = document.getElementById('ci-yaml');
            if (!pre) return;
            pre.select?.();
            const text = pre.textContent || '';
            if (!navigator.clipboard) {
                toast('Clipboard not available in this browser.', 'error');
                return;
            }
            try {
                await navigator.clipboard.writeText(text);
                toast('Workflow YAML copied to clipboard.', 'success');
            } catch {
                toast('Could not copy to clipboard.', 'error');
            }
            return;
        }

        // ── Copy logs button (deployments show) ───────────────────────────
        if (target.closest('[data-copy-logs]')) {
            const pre = document.getElementById('deployment-log');
            if (!pre) return;
            const text = pre.textContent || '';
            if (!navigator.clipboard) {
                toast('Clipboard not available in this browser.', 'error');
                return;
            }
            navigator.clipboard.writeText(text).then(
                () => toast('Logs copied to clipboard.', 'success'),
                () => toast('Could not copy logs.', 'error')
            );
            return;
        }

        const link = target.closest('a');
        if (!link) return;
        if (link.target && link.target !== '_self') return;
        if (link.hasAttribute('download')) return;

        const href = link.getAttribute('href') || '';
        if (!href || href.startsWith('#')) return;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button === 1) return;

        showGlobalLoader();
    });

    // ── Live log polling on deployment detail page ────────────────────────
    const container = document.querySelector('[data-deployment-project]');
    if (container && axios) {
        const projectId    = container.getAttribute('data-deployment-project');
        const deploymentId = container.getAttribute('data-deployment-id');
        const logPre       = document.getElementById('deployment-log');

        if (projectId && deploymentId && logPre) {
            // Incremental: ask only for log bytes after what we already have (cheap on mobile data).
            let offset = null;
            let failures = 0;
            const poll = async () => {
                try {
                    const params = offset === null ? {} : { offset };
                    const res  = await axios.get(`/projects/${projectId}/deployments/${deploymentId}/status`, { params });
                    const data = res.data || {};
                    failures = 0;

                    const nearBottom = logPre.scrollHeight - logPre.scrollTop - logPre.clientHeight < 80;
                    if (offset === null || (typeof data.log_length === 'number' && data.log_length < offset)) {
                        logPre.textContent = data.log_chunk ?? data.log ?? '';
                    } else if (data.log_chunk) {
                        logPre.textContent += data.log_chunk;
                    }
                    if (typeof data.log_length === 'number') offset = data.log_length;
                    if (nearBottom) logPre.scrollTop = logPre.scrollHeight;

                    if (data.status) {
                        container.dataset.deploymentStatus = data.status;
                        updateDeploymentStatusBadge(data.status);
                    }

                    if (data.status === 'running' || data.status === 'queued') {
                        setTimeout(poll, data.status === 'running' ? 2500 : 4000);
                    } else if (data.status) {
                        // Refresh page to show final status badge, timestamps, etc.
                        window.location.reload();
                    }
                } catch {
                    // Flaky network: back off and keep trying instead of giving up.
                    failures += 1;
                    setTimeout(poll, Math.min(30000, 3000 * 2 ** Math.min(failures, 4)));
                }
            };

            const currentStatus = container.dataset.deploymentStatus;
            if (currentStatus === 'running' || currentStatus === 'queued') {
                setTimeout(poll, 1500);
            }
        }
    }

    initBillingScopes();
    syncCheckoutPaymentMethod();
    syncUptimeTypeFields();
    detectLocalPricing();

    pollNotifications();
    if (document.getElementById('notif-wrapper')) {
        setInterval(pollNotifications, 30000);
    }

    if (document.querySelector('[data-home-hero-terminal]')) {
        import('./home-hero-terminal.js');
    }

    if (document.querySelector('[data-motion-hero], [data-motion-section]')) {
        import('./marketing-home.js');
    }
});
