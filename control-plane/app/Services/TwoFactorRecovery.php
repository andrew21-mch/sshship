<?php

namespace App\Services;

use App\Mail\SimpleAlertMail;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Account recovery for users who lost their authenticator device and recovery codes.
 *
 * Clears the user's TOTP secret and recovery codes so they can sign in with their
 * password alone and enroll a new device. Their existing sessions and "remember me"
 * token are revoked, the action is audited, and the user is emailed so an
 * unexpected reset does not go unnoticed.
 *
 * Callers are responsible for verifying the requester's identity out of band
 * before calling this; the reset itself removes a security factor.
 */
class TwoFactorRecovery
{
    /**
     * @param  string  $channel  'admin_panel' or 'cli'
     */
    public function reset(User $target, ?User $actor, string $reason, string $channel): void
    {
        DB::transaction(function () use ($target): void {
            $target->forceFill([
                'two_factor_secret'         => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at'   => null,
                'remember_token'            => Str::random(60),
            ])->save();

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table', 'sessions'))
                    ->where('user_id', $target->id)
                    ->delete();
            }
        });

        AuditLog::record('auth.two_factor_reset', $target, [
            'target_user_id' => $target->id,
            'target_email'   => $target->email,
            'actor_user_id'  => $actor?->id,
            'actor_email'    => $actor?->email,
            'reason'         => $reason,
            'channel'        => $channel,
        ], $actor ?? $target);

        $this->notifyUser($target);
    }

    private function notifyUser(User $user): void
    {
        if (! is_string($user->email) || $user->email === '') {
            return;
        }

        try {
            Mail::to($user->email)->locale($user->preferredLocale())->send(new SimpleAlertMail(
                subjectLine: 'Two-factor authentication was reset on your account',
                title: 'Your two-factor authentication was reset',
                body: 'An administrator removed two-factor authentication from your account at your request. '
                    .'You can now sign in with your password. Set up a new authenticator right away. '
                    .'If you did not ask for this, reset your password and contact support immediately.',
                link: route('two-factor.show'),
                recipientName: $user->name,
            ));
        } catch (\Throwable $e) {
            Log::warning('2FA reset notice email failed for user #'.$user->id.': '.$e->getMessage());
        }
    }
}
