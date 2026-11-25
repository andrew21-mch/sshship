<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\InAppNotification;
use App\Models\ServerDomain;
use App\Models\User;
use App\Services\ServerService;
use App\Services\Ssl\DnsResolver;
use App\Services\Ssl\NginxSiteBuilder;
use App\Services\Ssl\ServerTlsScanner;
use App\Services\Ssl\SslSetupService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Issue (or renew) SSL for a hostname on a server, one visible step at a time:
 *   dns → [site] → prepare → request → renewal → scan → verify
 * Each step's status and server output is saved as it happens (server_domains.ssl_steps), so the
 * UI can show exactly what is running and where it failed.
 */
class IssueServerDomainCertJob implements ShouldQueue
{
    use Queueable;

    public const STEPS = ['dns', 'site', 'prepare', 'request', 'renewal', 'scan', 'verify'];

    public int $tries = 1;

    public int $timeout = 600;

    private ServerDomain $domain;

    /** @var list<array<string, mixed>> */
    private array $steps = [];

    public function __construct(
        public int $serverDomainId,
        public ?int $actorId = null,
        public bool $forceRenew = false,
        /** When set, create an NGINX site first: ['type' => 'proxy'|'static', 'port' => int, 'root' => string, 'www' => bool] */
        public ?array $site = null,
    ) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        $serverId = ServerDomain::query()->whereKey($this->serverDomainId)->value('server_id') ?? 0;

        // One certbot run per server at a time (certbot itself takes a lock).
        return [(new WithoutOverlapping('certbot-server:'.$serverId))->releaseAfter(20)->expireAfter($this->timeout + 60)];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    /** The steps a run will show, so the UI can draw them before the job starts. */
    public static function plannedSteps(bool $withSite): array
    {
        return array_map(
            fn ($k) => ['key' => $k, 'status' => 'pending', 'output' => null, 'error' => null, 'code' => null, 'started_at' => null, 'finished_at' => null],
            array_values(array_filter(self::STEPS, fn ($k) => $withSite || $k !== 'site')),
        );
    }

    public function handle(SslSetupService $ssl, ServerService $servers, ServerTlsScanner $scanner, NginxSiteBuilder $sites, DnsResolver $dns): void
    {
        $domain = ServerDomain::query()->with('server')->find($this->serverDomainId);
        if (! $domain || ! $domain->server) {
            return;
        }
        $this->domain = $domain;
        $this->steps = self::plannedSteps($this->site !== null);
        $this->save();

        $server = $domain->server;
        $names = $this->names($domain);
        $email = $this->actorId ? User::query()->whereKey($this->actorId)->value('email') : null;
        $sudo = $server->sudo_password;
        $exec = function (string $script, int $timeout) use ($servers, $server, $ssl): array {
            try {
                $res = $servers->execScript($server, $script, $timeout);
            } catch (\Throwable $e) {
                return ['ok' => false, 'output' => '', 'error' => __('Could not reach the server: :error', ['error' => $e->getMessage()])];
            }
            $raw = trim((string) ($res['output'] ?? '').(isset($res['message']) ? "\n".$res['message'] : ''));
            preg_match('/SSHSHIP_ERROR=(\w+)/', $raw, $m);
            $ok = (bool) ($res['ok'] ?? false) && ! $m;

            return ['ok' => $ok, 'raw' => $raw, 'code' => $m[1] ?? null, 'output' => self::clean($raw), 'error' => $ok ? null : $ssl->explain($m[1] ?? null, $raw)];
        };

        // 1. DNS — informational: certbot explains the failure precisely if this is wrong.
        $this->step('dns', function () use ($dns, $server, $names) {
            $serverIps = $dns->ips((string) $server->host);
            $lines = [__('Server :host → :ips', ['host' => $server->host, 'ips' => implode(', ', $serverIps) ?: '?'])];
            $warn = false;
            foreach ($names as $n) {
                $ips = $dns->ips($n);
                $match = $ips !== [] && array_intersect($ips, $serverIps) !== [];
                $warn = $warn || ! $match;
                $lines[] = ($match ? '✓ ' : '✗ ').$n.' → '.(implode(', ', $ips) ?: __('no A record'));
            }

            return ['ok' => true, 'warn' => $warn, 'output' => implode("\n", $lines),
                'error' => $warn ? __('DNS does not point to this server yet. Continuing — this works only behind a proxy like Cloudflare.') : null];
        });

        // 2. NGINX site (only for "Add domain").
        if ($this->site !== null && ! $this->step('site', fn () => $exec($sites->script($names, $this->site, $sudo), 240))) {
            return;
        }

        // 3–5. certbot.
        if (! $this->step('prepare', fn () => $exec($ssl->prepareScript($sudo), 300))) {
            return;
        }
        if (! $this->step('request', function () use ($exec, $ssl, $names, $email, $sudo) {
            $r = $exec($ssl->requestScript($names, $email, $this->forceRenew, $sudo), 300);
            if ($r['ok'] && ! str_contains((string) ($r['raw'] ?? ''), 'SSHSHIP_OK=1')) {
                $r['ok'] = false;
                $r['error'] = $ssl->explain(null, (string) ($r['raw'] ?? ''));
            }

            return $r;
        })) {
            return;
        }
        // Renewal scheduling failing does not undo a valid certificate: warn and continue.
        $this->step('renewal', function () use ($exec, $ssl, $sudo) {
            $r = $exec($ssl->renewalScript($sudo), 120);

            return $r['ok'] ? $r : ['ok' => true, 'warn' => true, 'output' => $r['output'], 'error' => __('Could not confirm automatic renewal. Check certbot.timer or cron on the server.')];
        });

        // 6. Does NGINX now serve it?
        if (! $this->step('scan', function () use ($scanner, $server) {
            $res = $scanner->scan($server);
            $this->domain->refresh();
            if (! $res['ok']) {
                return ['ok' => false, 'output' => '', 'error' => (string) ($res['message'] ?? '')];
            }
            $d = $this->domain;
            $out = $d->has_certificate
                ? __('NGINX serves a certificate for :host from :issuer, valid until :date.', [
                    'host' => $d->hostname, 'issuer' => $d->certificate_issuer ?: '?', 'date' => $d->certificate_expires_at?->toDateString() ?? '?'])
                : __('NGINX does not serve any certificate for :host on port 443.', ['host' => $d->hostname]);

            return $d->httpsActive()
                ? ['ok' => true, 'output' => $out]
                : ['ok' => false, 'output' => $out, 'error' => __('certbot finished but NGINX is not serving the new certificate for this hostname yet. Check the NGINX site and reload it.')];
        })) {
            return;
        }

        // 7. From the internet.
        if (! $this->step('verify', function () {
            $url = 'https://'.$this->domain->hostname.'/';
            try {
                $res = Http::timeout(12)->connectTimeout(8)->withoutRedirecting()->get($url);
                $this->domain->forceFill(['verified_public' => true])->save();

                return ['ok' => true, 'output' => __(':url answered HTTP :code over a trusted HTTPS connection.', ['url' => $url, 'code' => $res->status()])];
            } catch (\Throwable $e) {
                $this->domain->forceFill(['verified_public' => false])->save();

                return ['ok' => false, 'output' => $e->getMessage(), 'error' => __('The certificate is installed, but https://:host is not reachable from the internet. Open port 443 in your firewall / cloud security group.', ['host' => $this->domain->hostname])];
            }
        })) {
            return;
        }

        $this->finish(true, null);
    }

    /**
     * Run one step: mark it running (saved, so the UI shows it), then record the result.
     * Returns false when the run must stop (the failure is already recorded).
     */
    private function step(string $key, callable $fn): bool
    {
        $i = array_search($key, array_column($this->steps, 'key'), true);
        if ($i === false) {
            return true;
        }
        $this->steps[$i]['status'] = 'running';
        $this->steps[$i]['started_at'] = now()->toIso8601String();
        $this->save();

        $r = $fn();
        $this->steps[$i]['status'] = ! $r['ok'] ? 'failed' : (! empty($r['warn']) ? 'warning' : 'done');
        $this->steps[$i]['output'] = Str::limit((string) ($r['output'] ?? ''), 8000, "\n…") ?: null;
        $this->steps[$i]['error'] = $r['error'] ?? null;
        $this->steps[$i]['code'] = $r['code'] ?? null; // e.g. sudo_password_needed → UI asks for it
        $this->steps[$i]['finished_at'] = now()->toIso8601String();

        if (! $r['ok']) {
            foreach ($this->steps as $j => $s) {
                if ($s['status'] === 'pending') {
                    $this->steps[$j]['status'] = 'skipped';
                }
            }
            $this->save();
            $this->finish(false, (string) ($r['error'] ?? __('Certificate setup failed. See the log below for details.')));

            return false;
        }
        $this->save();

        return true;
    }

    private function save(): void
    {
        $log = collect($this->steps)
            ->filter(fn ($s) => filled($s['output']))
            ->map(fn ($s) => '--- '.$s['key']." ---\n".$s['output'])
            ->implode("\n");
        $this->domain->forceFill(['ssl_steps' => $this->steps, 'ssl_log' => Str::limit($log, 20000, "\n…") ?: null])->save();
    }

    /** @return list<string> */
    private function names(ServerDomain $domain): array
    {
        $names = [$domain->hostname];
        if ($this->site !== null) {
            if (! empty($this->site['www']) && ! str_starts_with($domain->hostname, 'www.')) {
                $names[] = 'www.'.$domain->hostname;
            }

            return $names;
        }
        // Cover the www / apex twin in the same NGINX site with one certificate.
        $twin = str_starts_with($domain->hostname, 'www.') ? substr($domain->hostname, 4) : 'www.'.$domain->hostname;
        $hasTwin = ServerDomain::query()
            ->where('server_id', $domain->server_id)
            ->where('hostname', $twin)
            ->where('nginx_file', $domain->nginx_file)
            ->exists();
        if ($hasTwin) {
            $names[] = $twin;
        }

        return $names;
    }

    /** Drop our internal marker lines from what people read. */
    private static function clean(string $out): string
    {
        return trim(preg_replace('/^SSHSHIP_[A-Z_]+(=.*)?$\R?/m', '', $out) ?? $out);
    }

    private function finish(bool $ok, ?string $error): void
    {
        $domain = $this->domain;
        $domain->forceFill([
            'ssl_status' => $ok ? null : 'failed',
            'ssl_error' => $ok ? null : Str::limit((string) $error, 490),
        ])->save();

        AuditLog::record($ok ? 'ssl.server_domain_issued' : 'ssl.server_domain_failed', $domain->server, [
            'hostname' => $domain->hostname,
            'error' => $ok ? null : Str::limit((string) $error, 200),
        ]);

        if ($this->actorId) {
            InAppNotification::notify(
                $this->actorId,
                $ok ? 'ssl.issued' : 'ssl.failed',
                $ok ? __('HTTPS is live for :domain', ['domain' => $domain->hostname]) : __('SSL failed for :domain', ['domain' => $domain->hostname]),
                $ok ? __('Verified from the internet.') : $error,
                route('domains.index', ['server' => $domain->server_id]),
            );
        }
    }
}
