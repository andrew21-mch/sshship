/**
 * Hero terminal: scrollback of commands + streamed output; active prompt at bottom.
 */
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/** @typedef {{ cmd: string, out: string[], streamMs?: number }} Scene */

/** @type {Scene[]} */
const SCENES = [
    {
        cmd: 'uptime',
        out: [' 14:32:01 up 42 days,  3:12,  1 user,  load average: 0.08, 0.11, 0.09'],
    },
    {
        cmd: 'sshship metrics snapshot --server prod-01',
        out: [
            'METRIC          VALUE    THRESH',
            '──────────────  ───────  ─────',
            'cpu_pct         12%      ok',
            'mem_pct         41%      ok',
            'disk_root_pct   67%      warn',
            'load_1m         0.42     ok',
            '  snapshot saved · next run in 60s',
        ],
        streamMs: 42,
    },
    {
        cmd: 'curl -sS --max-time 3 https://checkout-api.local/health | jq .',
        out: ['{', '  "status": "ok",', '  "latency_ms": 4,', '  "db": "up"', '}'],
        streamMs: 50,
    },
    {
        cmd: "journalctl -u nginx --since '5 min ago' | grep -cE ' (502|504) '",
        out: ['0'],
    },
    {
        cmd: 'sshship alerts list --state armed',
        out: [
            'RULE            SEVERITY  LAST',
            '──────────────  ────────  ───────────',
            'disk_threshold  warning   OK @ 2m',
            'cpu_spike       warning   OK @ 2m',
            'mem_pressure    info      OK @ 2m',
        ],
        streamMs: 38,
    },
    {
        cmd: 'df -hT / /var /tmp',
        out: [
            'Filesystem     Type  Size  Used Avail Use% Mounted on',
            '/dev/sda1      ext4   40G   14G   24G  37% /',
            '/dev/sda2      ext4  200G   88G  103G  47% /var',
            'tmpfs          tmpfs 7.8G  1.2G  6.6G  16% /tmp',
        ],
        streamMs: 32,
    },
    {
        cmd: 'free -h && echo "---" && vmstat 1 2 | tail -1',
        out: [
            '              total        used        free      shared  buff/cache   available',
            'Mem:           7.8Gi       3.2Gi       1.1Gi       120Mi       3.5Gi       4.2Gi',
            'Swap:          2.0Gi          0B       2.0Gi',
            '---',
            ' r  b   swpd   free   buff  cache   si   so    bi    bo   in   cs us sy id wa',
            ' 0  0      0 1.1Gi  120Mi 3.5Gi    0    0     4     8  120  88  8  4 88  0  0',
        ],
        streamMs: 36,
    },
    {
        cmd: 'docker compose -f docker-compose.prod.yml ps --format table',
        out: [
            'NAME          IMAGE           STATUS         PORTS',
            'api-1         api:7.2.1       Up 3 days      0.0.0.0:80->8080/tcp',
            'worker-1      worker:7.2.1    Up 3 days      6379/tcp',
            'redis-1       redis:7-alpine  Up 3d (healthy) 6379/tcp',
        ],
        streamMs: 40,
    },
    {
        cmd: 'sshship deploy status --project checkout-api',
        out: [
            'ID    BRANCH  STATUS     STARTED   DURATION',
            '847   main    success    2m ago    8s',
            '846   main    success    1h ago    7s',
        ],
        streamMs: 44,
    },
    {
        cmd: 'tail -n 3 /var/log/app/laravel.log',
        out: [
            '[2026-07-17 14:31:02] production.INFO: queue worker heartbeat',
            '[2026-07-17 14:31:45] production.INFO: job metrics: ok',
            '[2026-07-17 14:31:58] production.WARNING: slow query 480ms',
        ],
        streamMs: 48,
    },
];

const MAX_HISTORY_NODES = 52;

function run() {
    const root = document.querySelector('[data-home-hero-terminal]');
    if (!root) return;

    const historyEl = root.querySelector('[data-terminal-history]');
    const scrollEl = root.querySelector('[data-terminal-scroll]');
    const cmdEl = root.querySelector('[data-terminal-cmd]');
    const cursorEl = root.querySelector('[data-terminal-cursor]');
    if (!historyEl || !cmdEl || !scrollEl) return;

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const typeMs = () => (reduceMotion ? 0 : 20 + Math.random() * 30);
    const pause = (ms) => (reduceMotion ? sleep(0) : sleep(ms));

    function scrollToBottom() {
        scrollEl.scrollTop = scrollEl.scrollHeight;
    }

    function trimHistory() {
        while (historyEl.children.length > MAX_HISTORY_NODES) {
            historyEl.removeChild(historyEl.firstChild);
        }
    }

    function appendPromptCommand(cmd) {
        const row = document.createElement('div');
        row.className = 'text-slate-300';
        row.innerHTML = `<span class="text-indigo-400/90">user@prod</span><span class="text-slate-600">:</span><span class="text-sky-400/80">~</span><span class="text-slate-500">$ </span><span class="text-slate-200">${escapeHtml(cmd)}</span>`;
        historyEl.appendChild(row);
        trimHistory();
        scrollToBottom();
    }

    function escapeHtml(s) {
        const d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    async function typeString(str) {
        cmdEl.textContent = '';
        for (let i = 0; i <= str.length; i++) {
            cmdEl.textContent = str.slice(0, i);
            await sleep(typeMs());
        }
    }

    async function emitOutput(lines, streamMs) {
        const perLine = reduceMotion ? 0 : (streamMs ?? 30 + Math.random() * 28);
        const pre = document.createElement('pre');
        pre.className =
            'text-emerald-400/88 text-[0.62rem] sm:text-[0.72rem] leading-snug whitespace-pre-wrap font-mono border-l border-emerald-500/30 pl-2 my-1';
        historyEl.appendChild(pre);
        trimHistory();

        let acc = '';
        for (const line of lines) {
            acc += (acc ? '\n' : '') + line;
            pre.textContent = acc;
            scrollToBottom();
            if (perLine > 0) await sleep(perLine);
        }
    }

    async function runScene(scene) {
        await typeString(scene.cmd);
        await pause(180 + Math.random() * 160);
        cmdEl.textContent = '';
        appendPromptCommand(scene.cmd);
        await emitOutput(scene.out, scene.streamMs);
        await pause(320 + Math.random() * 220);
    }

    async function loop() {
        if (reduceMotion) {
            cmdEl.textContent = SCENES[0].cmd;
            cursorEl?.classList.add('hidden');
            const boot = document.createElement('div');
            boot.className = 'text-slate-600 text-[0.6rem] mb-2';
            boot.textContent = 'Linux prod-01 · ssh session';
            historyEl.appendChild(boot);
            appendPromptCommand(SCENES[0].cmd);
            const pre = document.createElement('pre');
            pre.className =
                'text-emerald-400/88 text-[0.62rem] sm:text-[0.72rem] leading-snug whitespace-pre-wrap font-mono border-l border-emerald-500/30 pl-2 my-1';
            pre.textContent = SCENES[0].out.join('\n');
            historyEl.appendChild(pre);
            scrollToBottom();
            return;
        }

        const boot = document.createElement('div');
        boot.className = 'text-slate-600 text-[0.6rem] sm:text-[0.65rem] space-y-0.5 mb-2';
        boot.innerHTML =
            '<div>Linux prod-01 6.8.0 · tty1</div><div>Last login: Fri Jul 17 14:28:02 UTC 2026 from 10.0.0.1</div>';
        historyEl.appendChild(boot);
        scrollToBottom();

        let i = 0;
        for (;;) {
            await runScene(SCENES[i % SCENES.length]);
            i++;
        }
    }

    loop().catch(() => {});
}

run();
