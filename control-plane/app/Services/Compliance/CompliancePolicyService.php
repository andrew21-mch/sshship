<?php

namespace App\Services\Compliance;

class CompliancePolicyService
{
    /**
     * @return array{flag:bool, severity:'info'|'warn'|'high', rule:?string, reason:?string, normalized_license:?string}
     */
    public function evaluate(?string $license): array
    {
        $lic = $this->normalize($license);

        if (! $lic) {
            return [
                'flag' => true,
                'severity' => 'warn',
                'rule' => 'unknown_license',
                'reason' => 'License is missing or unknown.',
                'normalized_license' => null,
            ];
        }

        // Strong copyleft / network copyleft: typically incompatible with closed-source SaaS usage
        // unless the user is willing to comply with source distribution requirements.
        $denyHigh = [
            'AGPL-3.0',
            'AGPL-3.0-only',
            'AGPL-3.0-or-later',
        ];
        if (in_array($lic, $denyHigh, true)) {
            return [
                'flag' => true,
                'severity' => 'high',
                'rule' => 'denylist',
                'reason' => 'AGPL license detected (network copyleft). Review distribution obligations or replace package.',
                'normalized_license' => $lic,
            ];
        }

        $denyWarn = [
            'GPL-3.0',
            'GPL-3.0-only',
            'GPL-3.0-or-later',
            'GPL-2.0',
            'GPL-2.0-only',
            'GPL-2.0-or-later',
            'LGPL-3.0',
            'LGPL-3.0-only',
            'LGPL-3.0-or-later',
            'LGPL-2.1',
            'LGPL-2.1-only',
            'LGPL-2.1-or-later',
        ];
        if (in_array($lic, $denyWarn, true)) {
            return [
                'flag' => true,
                'severity' => 'warn',
                'rule' => 'denylist',
                'reason' => 'Copyleft license detected. Validate compatibility with your distribution model.',
                'normalized_license' => $lic,
            ];
        }

        return [
            'flag' => false,
            'severity' => 'info',
            'rule' => null,
            'reason' => null,
            'normalized_license' => $lic,
        ];
    }

    private function normalize(?string $license): ?string
    {
        if (! is_string($license)) {
            return null;
        }
        $s = trim($license);
        if ($s === '' || $s === 'UNKNOWN' || $s === 'UNLICENSED' || $s === 'NOASSERTION') {
            return null;
        }

        // Normalize common variants
        $s = str_replace(['(', ')'], '', $s);
        $s = preg_replace('/\s+/', ' ', $s) ?: $s;

        // A lot of tools output "MIT*" or "MIT OR Apache-2.0"
        if (str_contains($s, ' OR ') || str_contains($s, ' AND ')) {
            return $s; // keep expression as-is; we still treat as known
        }

        return $s;
    }
}

