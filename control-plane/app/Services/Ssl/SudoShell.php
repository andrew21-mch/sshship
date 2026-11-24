<?php

namespace App\Services\Ssl;

/**
 * Bash preamble that gets root for the rest of a script, for SSH users that are not root.
 *
 *   1. root                     → SUDO=""
 *   2. passwordless sudo        → SUDO="sudo -n"
 *   3. sudo with a password     → unlock once with the saved password (sudo -S -v), then "sudo -n"
 *                                 reuses that ticket for the rest of this session.
 *
 * The password travels base64-encoded inside the script (never as an argument, never printed) and
 * is piped to sudo's stdin only. On failure the script prints one precise SSHSHIP_ERROR code:
 *   sudo_password_needed  sudo asks for a password and none is saved
 *   sudo_password_wrong   the saved password was rejected
 *   no_sudo               the user may not use sudo at all
 *   sudo_no_cache         password accepted but sudo does not keep the ticket (timestamp_timeout=0)
 */
final class SudoShell
{
    /**
     * @param  bool  $required  false = continue without root (read-only scans), SUDO stays ""
     */
    public static function header(?string $password, bool $required = true): string
    {
        $b64 = base64_encode((string) $password);
        $fail = $required ? 'exit 1' : 'SUDO=""; SSHSHIP_NO_ROOT=1';

        // The executor runs scripts with `bash -se`. -e would abort on harmless "no match" exits
        // (grep finding nothing) before we can report anything, so these scripts handle errors explicitly.
        return <<<BASH
set +e
set -uo pipefail
SUDO=""
SSHSHIP_NO_ROOT=0
if [ "\$(id -u)" != "0" ]; then
  if sudo -n true 2>/dev/null; then
    SUDO="sudo -n"
  else
    SSHSHIP_PW="\$(printf '%s' '{$b64}' | base64 -d 2>/dev/null)"
    SSHSHIP_SUDO_MSG="\$(sudo -n true 2>&1 || true)"
    if [ -n "\$SSHSHIP_PW" ]; then
      if printf '%s\\n' "\$SSHSHIP_PW" | sudo -S -p '' -v 2>/dev/null; then
        if sudo -n true 2>/dev/null; then
          SUDO="sudo -n"
        else
          echo "SSHSHIP_ERROR=sudo_no_cache"; {$fail}
        fi
      elif printf '%s' "\$SSHSHIP_SUDO_MSG" | grep -qiE 'not in the sudoers|not allowed|may not run sudo'; then
        echo "SSHSHIP_ERROR=no_sudo"; {$fail}
      else
        echo "SSHSHIP_ERROR=sudo_password_wrong"; {$fail}
      fi
    elif printf '%s' "\$SSHSHIP_SUDO_MSG" | grep -qiE 'password is required|a password is required'; then
      echo "SSHSHIP_ERROR=sudo_password_needed"; {$fail}
    else
      echo "SSHSHIP_ERROR=no_sudo"; {$fail}
    fi
    unset SSHSHIP_PW
  fi
fi
[ -n "\$SUDO" ] && echo "==> Using sudo as \$(id -un)" || { [ "\$(id -u)" = "0" ] && echo "==> Running as root"; }
BASH;
    }

    /** A tiny script that only proves sudo works (for the "Save & test" button). */
    public static function testScript(?string $password): string
    {
        return self::header($password)."\necho \"SSHSHIP_SUDO_OK user=\$(id -un)\"\n";
    }

    /** Error codes this preamble can print. */
    public const ERRORS = ['sudo_password_needed', 'sudo_password_wrong', 'no_sudo', 'sudo_no_cache'];
}
