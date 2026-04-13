<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Exception\NoKeyLoadedException;

class SshPrivateKey implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            return;
        }
        if (! is_string($value)) {
            $fail('The SSH private key must be a string.');

            return;
        }

        $k = $this->normalizeKey($value);
        if ($k === '') {
            return;
        }

        // Common paste failure: key ends up as a single wrapped line (no newlines).
        // ssh-keygen/OpenSSH often fails to load these even if parsable elsewhere.
        if (! str_contains($k, "\n")) {
            $fail('Invalid SSH private key formatting. Paste the key with line breaks (BEGIN line, base64 lines, END line).');

            return;
        }

        // OpenSSH tooling is picky about key container formats. In particular, PKCS#8
        // ("BEGIN PRIVATE KEY") regularly fails with "error in libcrypto" in ssh-keygen.
        $firstLine = trim(strtok($k, "\n") ?: '');
        if (str_contains($firstLine, 'BEGIN PRIVATE KEY')) {
            $fail('Unsupported SSH private key format (PKCS#8). Generate an OpenSSH key with: ssh-keygen -t ed25519 -N ""');

            return;
        }

        try {
            // Will throw if truncated / corrupt / encrypted with a passphrase.
            PublicKeyLoader::loadPrivateKey($k);
        } catch (NoKeyLoadedException) {
            $fail('Invalid SSH private key. Paste the full key including the BEGIN/END lines, and ensure it has no passphrase.');
            return;
        } catch (\Throwable) {
            $fail('Invalid SSH private key.');
            return;
        }

        // Validate using ssh-keygen too (matches executor/OpenSSH behavior).
        // This catches keys that parse but still fail with "error in libcrypto" on the VPS.
        if ($this->hasCommand('ssh-keygen')) {
            $tmp = sys_get_temp_dir().'/sshship-key-'.getmypid().'-'.bin2hex(random_bytes(4)).'.key';
            try {
                file_put_contents($tmp, $k);
                @chmod($tmp, 0600);
                $out = [];
                $rc = 0;
                @exec('ssh-keygen -y -f '.escapeshellarg($tmp).' 2>&1', $out, $rc);
                if ($rc !== 0) {
                    $stderr = trim(implode("\n", array_slice($out, 0, 3)));
                    $hint = $stderr !== '' ? " ({$stderr})" : '';
                    $fail('This SSH private key is not usable by OpenSSH (ssh-keygen failed) (first line: '.$firstLine.')'.$hint.'. Generate a new key with: ssh-keygen -t ed25519 -N ""');
                }
            } catch (\Throwable) {
                // ignore; phpseclib already validated structure
            } finally {
                @unlink($tmp);
            }
        }
    }

    private function normalizeKey(string $raw): string
    {
        // Normalize line endings and trim per-line whitespace to avoid paste artifacts.
        $raw = str_replace("\r", '', $raw);
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        $lines = preg_split("/\n/u", $raw) ?: [];
        $lines = array_map(static fn (string $l) => trim($l), $lines);

        while ($lines !== [] && ($lines[0] ?? '') === '') {
            array_shift($lines);
        }
        while ($lines !== [] && (($lines[count($lines) - 1] ?? '') === '')) {
            array_pop($lines);
        }

        return implode("\n", $lines);
    }

    private function hasCommand(string $cmd): bool
    {
        $rc = 1;
        @exec('command -v '.escapeshellarg($cmd).' >/dev/null 2>&1', $out, $rc);

        return $rc === 0;
    }
}

