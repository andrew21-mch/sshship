import '../css/app.css';
import './bootstrap';

function toast(message, variant = 'info') {
    if (typeof window.showToast === 'function') {
        window.showToast(message, { variant });
    } else {
        // Fallback if layout omitted the partial (should not happen in app UI)
        console.warn(message);
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const axios = window.axios;
    if (!axios) return;

    // Delegated click handler for interactive elements
    document.addEventListener('click', async (event) => {
        const target = event.target;

        // ── SSH test buttons (servers index) ──────────────────────────────
        const sshBtn = target.closest('[data-test-ssh]');
        if (sshBtn) {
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
    });

    // ── Live log polling on deployment detail page ────────────────────────
    const container = document.querySelector('[data-deployment-project]');
    if (container) {
        const projectId    = container.getAttribute('data-deployment-project');
        const deploymentId = container.getAttribute('data-deployment-id');
        const logPre       = document.getElementById('deployment-log');

        if (projectId && deploymentId && logPre) {
            const poll = async () => {
                try {
                    const res  = await axios.get(`/projects/${projectId}/deployments/${deploymentId}/status`);
                    const data = res.data || {};
                    if (typeof data.log === 'string') {
                        logPre.textContent = data.log;
                        logPre.scrollTop   = logPre.scrollHeight;
                    }
                    if (data.status === 'running') {
                        setTimeout(poll, 4000);
                    } else {
                        // Refresh page to show final status badge, timestamps, etc.
                        window.location.reload();
                    }
                } catch {
                    // stop polling silently
                }
            };

            // Only start polling if the deployment is currently running
            if (container.closest('[data-deployment-id]')) {
                const statusBadge = document.querySelector('[data-deployment-project]')
                    ?.previousElementSibling
                    ?.querySelector('[class*="sky"]');
                // Simpler: check if page has a "running" status span
                const isRunning = document.body.textContent.includes('Running');
                if (isRunning) {
                    setTimeout(poll, 4000);
                }
            }
        }
    }

    if (document.querySelector('[data-home-hero-terminal]')) {
        import('./home-hero-terminal.js');
    }
});
