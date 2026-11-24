<?php

namespace App\Services;

use App\Mail\LoginAlertMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AuthLoginNotifier
{
    public function notify(User $user, Request $request, string $via): void
    {
        if (! ($user->login_alert_email_enabled ?? true)) {
            return;
        }

        if (! is_string($user->email) || $user->email === '') {
            return;
        }

        try {
            Mail::to($user->email)->locale($user->preferredLocale())->send(new LoginAlertMail(
                user: $user,
                via: $this->viaLabel($via),
                ip: (string) $request->ip(),
                userAgent: $this->shortUserAgent($request->userAgent()),
                loggedInAt: now()->timezone(config('app.timezone', 'UTC'))->format('D, M j, Y g:i A T'),
            ));
        } catch (\Throwable $e) {
            Log::warning('Login alert email failed for user #'.$user->id.': '.$e->getMessage());
        }
    }

    private function viaLabel(string $via): string
    {
        return match ($via) {
            'password' => 'Email and password',
            'totp' => 'Two-factor code',
            'recovery_code' => 'Recovery code',
            'google' => 'Google',
            'github' => 'GitHub',
            'api' => 'API token',
            default => ucfirst(str_replace('_', ' ', $via)),
        };
    }

    private function shortUserAgent(?string $ua): string
    {
        $ua = trim((string) $ua);
        if ($ua === '') {
            return 'Unknown browser';
        }

        return strlen($ua) > 240 ? substr($ua, 0, 237).'…' : $ua;
    }
}
