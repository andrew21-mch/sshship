{{-- PM2 processes + logs (Pro+, docker_monitoring plan) --}}
<div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
    <div class="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-200">PM2</h2>
            <p class="text-[11px] text-slate-500 mt-0.5">Node.js processes managed by PM2 — status, CPU/RAM, and logs.</p>
        </div>
        <button type="button" onclick="pm2Refresh()"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] text-slate-400 hover:bg-slate-800 hover:text-slate-200 transition-colors">
            Refresh
        </button>
    </div>

    <div class="px-5 py-4 space-y-3">
        <div id="pm2-msg" class="hidden text-xs"></div>

        <div class="flex flex-wrap items-end gap-3">
            <div class="space-y-1">
                <label class="text-[10px] text-slate-400 uppercase tracking-wider">Process</label>
                <select id="pm2-process" class="min-w-64 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                    <option value="">Loading…</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="text-[10px] text-slate-400 uppercase tracking-wider">Lines</label>
                <input id="pm2-lines" type="number" min="10" max="5000" value="200"
                       class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
            </div>
            <div class="space-y-1">
                <label class="text-[10px] text-slate-400 uppercase tracking-wider">Filter</label>
                <input id="pm2-filter" placeholder="optional"
                       class="w-56 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
            </div>
            <button type="button" onclick="pm2LoadLogs()"
                    class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                View logs
            </button>
            <button type="button" onclick="pm2ToggleStream()"
                    class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                Live stream
            </button>
            <a id="pm2-download" href="#"
               class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                Download
            </a>
        </div>

        <div class="overflow-x-auto rounded-lg border border-slate-800">
            <table class="w-full text-xs">
                <thead class="bg-slate-800/40 border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-3 py-2 text-left">Name</th>
                        <th class="px-3 py-2 text-left hidden md:table-cell">ID</th>
                        <th class="px-3 py-2 text-left">Status</th>
                        <th class="px-3 py-2 text-left hidden lg:table-cell">CPU</th>
                        <th class="px-3 py-2 text-left hidden lg:table-cell">Memory</th>
                        <th class="px-3 py-2 text-left hidden xl:table-cell">Restarts</th>
                    </tr>
                </thead>
                <tbody id="pm2-table" class="divide-y divide-slate-800/50">
                    <tr><td class="px-3 py-3 text-slate-500" colspan="6">Loading…</td></tr>
                </tbody>
            </table>
        </div>

        <pre id="pm2-logs" class="hidden max-h-80 overflow-auto rounded-lg border border-slate-800 bg-slate-950 p-3 text-xs font-mono text-slate-300 whitespace-pre-wrap break-words"></pre>
    </div>
</div>
