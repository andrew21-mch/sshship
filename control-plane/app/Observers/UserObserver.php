<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditMeta;

class UserObserver
{
    public function updated(User $user): void
    {
        $raw = $user->getChanges();
        if (array_key_exists('password', $raw)) {
            AuditLog::record('auth.password_changed', $user, [], $user);
        }

        $changes = AuditMeta::modelChanges($user, [
            'password', 'remember_token', 'email_verified_at',
            'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at',
        ]);
        if ($changes === []) {
            return;
        }
        AuditLog::record('user.updated', $user, ['changes' => $changes], $user);
    }

    public function deleted(User $user): void
    {
        AuditLog::record('user.account_deleted', null, [
            'deleted_user_id' => $user->getKey(),
            'email'           => $user->email,
        ], auth()->user());
    }
}
