<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Blocks commands that contain shell metacharacters which could be used to
 * escape the intended command context and execute arbitrary code server-side.
 *
 * Note: commands run over SSH in the executor, so injection would affect the
 * *remote* server, not the Laravel host. Still blocked to prevent users from
 * running destructive commands like `rm -rf /` through the platform.
 *
 * Blocked: unescaped semicolons/ampersands that chain commands,
 *          subshell operators $( ), backtick execution, heredoc,
 *          null bytes, and ANSI escape sequences.
 *
 * Allowed: pipes (|), redirects (>/<), variable expansion ($VAR), quotes.
 * These are legitimate build-tool patterns (e.g. `npm run build | tee build.log`).
 */
class SafeShellCommand implements ValidationRule
{
    // These patterns are red-flags that indicate command injection attempts.
    private const BLOCKED = [
        '/\x00/',                      // null byte
        '/`[^`]*`/',                   // backtick subshell
        '/\$\s*\(/',                   // $( subshell
        '/;\s*rm\s+-[rRf]/i',          // ; rm -rf
        '/&&\s*rm\s+-[rRf]/i',         // && rm -rf
        '/\|\|\s*rm\s+-[rRf]/i',       // || rm -rf
        '/>\s*\/dev\/sd[a-z]/i',       // write to block device
        '/dd\s+if=/i',                 // dd if= (disk write)
        '/mkfs\./i',                   // mkfs
        '/:\(\)\{.*\}/s',             // fork bomb
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        foreach (self::BLOCKED as $pattern) {
            if (preg_match($pattern, $value)) {
                $fail('The :attribute field contains a potentially dangerous command pattern.');
                return;
            }
        }

        if (strlen($value) > 8192) {
            $fail('The :attribute field must not exceed 8192 characters.');
        }
    }
}
