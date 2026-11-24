<?php

namespace App\Services\Ssl;

/** Thin wrapper over PHP DNS functions so SSL setup can be tested without real lookups. */
class DnsResolver
{
    /** @return list<string> A and AAAA addresses for a hostname (an IP resolves to itself). */
    public function ips(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $out = [];
        try {
            foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $r) {
                if (! empty($r['ip'])) {
                    $out[] = $r['ip'];
                } elseif (! empty($r['ipv6'])) {
                    $out[] = $r['ipv6'];
                }
            }
        } catch (\Throwable) {
            // fall through to gethostbynamel
        }
        if ($out === []) {
            $out = (array) (@gethostbynamel($host) ?: []);
        }

        return array_values(array_unique($out));
    }
}
