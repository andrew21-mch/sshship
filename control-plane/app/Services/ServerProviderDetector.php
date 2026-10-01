<?php

namespace App\Services;

/**
 * Best-effort cloud/VPS provider detection from hostname or reverse DNS.
 * Manual selection always wins; detection never invents a provider with certainty.
 */
final class ServerProviderDetector
{
    /** @var list<string> */
    public const KNOWN = [
        'digitalocean',
        'hetzner',
        'aws',
        'gcp',
        'azure',
        'linode',
        'akamai',
        'vultr',
        'contabo',
        'ovh',
        'scaleway',
        'cloudflare',
        'oracle',
        'ibm',
        'other',
    ];

    /**
     * @return array{provider: string, confidence: 'high'|'medium'|'low'}|null
     */
    public function detect(string $host, bool $tryReverseDns = true): ?array
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return null;
        }

        if ($hit = $this->matchHostname($host)) {
            return $hit;
        }

        if ($tryReverseDns && filter_var($host, FILTER_VALIDATE_IP)) {
            $ptr = $this->reverseDns($host);
            if ($ptr && ($hit = $this->matchHostname($ptr))) {
                $hit['confidence'] = $hit['confidence'] === 'high' ? 'medium' : 'low';

                return $hit;
            }
        }

        return null;
    }

    public function label(?string $provider): string
    {
        return match ($provider) {
            'digitalocean' => 'DigitalOcean',
            'hetzner' => 'Hetzner',
            'aws' => 'Amazon Web Services (AWS)',
            'gcp' => 'Google Cloud (GCP)',
            'azure' => 'Microsoft Azure',
            'linode', 'akamai' => 'Akamai / Linode',
            'vultr' => 'Vultr',
            'contabo' => 'Contabo',
            'ovh' => 'OVHcloud',
            'scaleway' => 'Scaleway',
            'cloudflare' => 'Cloudflare',
            'oracle' => 'Oracle Cloud',
            'ibm' => 'IBM Cloud',
            'other' => 'Other',
            null, '' => 'Unknown',
            default => ucfirst((string) $provider),
        };
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public function options(): array
    {
        $out = [];
        foreach (self::KNOWN as $id) {
            $out[] = ['id' => $id, 'label' => $this->label($id)];
        }

        return $out;
    }

    /**
     * @return array{provider: string, confidence: 'high'|'medium'|'low'}|null
     */
    private function matchHostname(string $host): ?array
    {
        $patterns = [
            'digitalocean' => ['digitalocean.com', 'digitaloceanspaces.com', 'droplet'],
            'hetzner' => ['hetzner.', 'your-server.de', 'hetzner.cloud'],
            'aws' => ['amazonaws.com', 'awsglobalaccelerator.com', 'compute.amazonaws.com', 'ec2.'],
            'gcp' => ['googleusercontent.com', 'bc.googleusercontent.com', 'googleapis.com'],
            'azure' => ['cloudapp.azure.com', 'azure.com', 'microsoft.com'],
            'linode' => ['linode.com', 'linodeobjects.com', 'members.linode.com'],
            'akamai' => ['akamaitechnologies.com', 'linode.com'],
            'vultr' => ['vultr.com', 'vultrusercontent.com'],
            'contabo' => ['contabo.', 'contaboserver.net'],
            'ovh' => ['ovh.net', 'ovhcloud.com', 'vps.ovh'],
            'scaleway' => ['scaleway.com', 'scw.cloud'],
            'cloudflare' => ['cloudflare.com', 'cfargotunnel.com'],
            'oracle' => ['oraclecloud.com', 'oci.'],
            'ibm' => ['softlayer.com', 'ibm.com'],
        ];

        foreach ($patterns as $provider => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($host, $needle)) {
                    return [
                        'provider' => $provider === 'akamai' && str_contains($host, 'linode')
                            ? 'linode'
                            : $provider,
                        'confidence' => 'high',
                    ];
                }
            }
        }

        return null;
    }

    private function reverseDns(string $ip): ?string
    {
        try {
            $ptr = @gethostbyaddr($ip);
            if (! is_string($ptr) || $ptr === '' || $ptr === $ip) {
                return null;
            }

            return strtolower($ptr);
        } catch (\Throwable) {
            return null;
        }
    }
}
