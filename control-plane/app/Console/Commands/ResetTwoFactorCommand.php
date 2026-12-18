<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TwoFactorRecovery;
use Illuminate\Console\Command;

/**
 * Break-glass 2FA reset for when no admin can sign in (e.g. the only admin lost
 * their phone). Requires shell access to the control plane, which is the trust anchor.
 */
class ResetTwoFactorCommand extends Command
{
    protected $signature = 'sshship:2fa-reset
                            {email : Email of the user whose two-factor authentication should be removed}
                            {--reason= : Why the reset is being done (recorded in the audit log)}
                            {--force : Skip the confirmation prompt}';

    protected $aliases = ['stackpilot:2fa-reset'];

    protected $description = 'Remove two-factor authentication from a user who lost their authenticator and recovery codes.';

    public function handle(TwoFactorRecovery $recovery): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        /** @var User|null $user */
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user === null) {
            $this->components->error("No user found with email: {$email}");

            return self::FAILURE;
        }

        if (! $user->hasTwoFactorEnabled()) {
            $this->components->warn("{$user->email} does not have two-factor authentication enabled. Nothing to do.");

            return self::SUCCESS;
        }

        $reason = trim((string) $this->option('reason'));
        if ($reason === '') {
            if (! $this->input->isInteractive()) {
                $this->components->error('Pass --reason="..." to record why the reset is needed.');

                return self::FAILURE;
            }
            $reason = trim((string) $this->ask('Reason for the reset (recorded in the audit log)'));
            if ($reason === '') {
                $this->components->error('A reason is required.');

                return self::FAILURE;
            }
        }

        $label = $user->is_admin ? "{$user->email} (admin)" : $user->email;
        if (! $this->option('force') && ! $this->confirm("Remove two-factor authentication from {$label}? Their sessions will be signed out.")) {
            $this->components->info('Cancelled.');

            return self::SUCCESS;
        }

        $recovery->reset($user, null, $reason, 'cli');

        $this->components->info("Two-factor authentication removed for {$user->email}. They were emailed a notice.");
        $this->line('They can now sign in with their password and set up 2FA again at: '.route('two-factor.show'));

        return self::SUCCESS;
    }
}
