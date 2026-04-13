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

        $k = trim(str_replace("\r", '', $value));
        if ($k === '') {
            return;
        }

        // Common paste failure: key ends up as a single wrapped line (no newlines).
        // ssh-keygen/OpenSSH often fails to load these even if parsable elsewhere.
        if (! str_contains($k, "\n")) {
            $fail('Invalid SSH private key formatting. Paste the key with line breaks (BEGIN line, base64 lines, END line).');

            return;
        }

        try {
            // Will throw if truncated / corrupt / encrypted with a passphrase.
            PublicKeyLoader::loadPrivateKey($k);
        } catch (NoKeyLoadedException) {
            $fail('Invalid SSH private key. Paste the full key including the BEGIN/END lines, and ensure it has no passphrase.');
        } catch (\Throwable) {
            $fail('Invalid SSH private key.');
        }
    }
}

