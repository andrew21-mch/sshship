<?php

namespace App\Console\Commands;

use App\Mail\SimpleAlertMail;
use App\Models\BillingPayment;
use App\Models\InAppNotification;
use App\Models\Team;
use App\Models\User;
use App\Services\Messaging\SmsGateway;
use App\Services\Messaging\TelegramBot;
use App\Services\Messaging\WhatsAppSender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Prepaid plans (Mobile Money, cards) never auto-renew, so customers need a nudge.
 *
 * Stages: 7 days, 3 days, 1 day before expiry, and once just after expiry. Each stage is sent
 * at most once per expiry date; renewing moves plan_expires_at and starts a fresh cycle.
 * Email, in-app and Telegram go out at every stage; SMS/WhatsApp (paid) from 3 days on.
 */
class SendRenewalReminders extends Command
{
    protected $signature = 'billing:renewal-reminders {--dry-run}';
    protected $description = 'Remind workspace owners to renew prepaid plans before they expire.';

    /** stage => rank (higher = later). */
    private const STAGES = ['d7' => 1, 'd3' => 2, 'd1' => 3, 'expired' => 4];

    private const PHONE_STAGES = ['d3', 'd1', 'expired'];

    public function handle(SmsGateway $sms, WhatsAppSender $whatsapp, TelegramBot $telegram): int
    {
        $now = now();
        $sent = 0;

        Team::query()
            ->where('plan', '!=', 'free')
            ->where('renewal_reminders_enabled', true)
            ->whereNotNull('plan_expires_at')
            ->whereBetween('plan_expires_at', [$now->copy()->subDays(3), $now->copy()->addDays(7)])
            ->with('owner')
            ->chunkById(200, function ($teams) use (&$sent, $now, $sms, $whatsapp, $telegram) {
                foreach ($teams as $team) {
                    $stage = self::stageFor($team->plan_expires_at, $now);
                    if ($stage === null || ! $this->isDue($team, $stage) || ! $team->owner) {
                        continue;
                    }
                    if ($this->option('dry-run')) {
                        $this->line("[dry-run] team #{$team->id} {$stage}");

                        continue;
                    }

                    // Build every message (email, SMS, WhatsApp, Telegram) in the owner's language.
                    $previous = app()->getLocale();
                    app()->setLocale($team->owner->preferredLocale());
                    try {
                        $this->remind($team, $team->owner, $stage, $sms, $whatsapp, $telegram);
                    } finally {
                        app()->setLocale($previous);
                    }
                    $team->forceFill([
                        'renewal_reminder_stage' => $stage,
                        'renewal_reminder_for_expiry' => $team->plan_expires_at,
                    ])->save();
                    $sent++;
                }
            });

        $this->info("Renewal reminders sent: {$sent}");

        return self::SUCCESS;
    }

    public static function stageFor(\DateTimeInterface $expiresAt, \DateTimeInterface $now): ?string
    {
        $hours = ($expiresAt->getTimestamp() - $now->getTimestamp()) / 3600;

        return match (true) {
            $hours <= 0 && $hours > -72 => 'expired',
            $hours > 0 && $hours <= 24 => 'd1',
            $hours > 24 && $hours <= 72 => 'd3',
            $hours > 72 && $hours <= 168 => 'd7',
            default => null,
        };
    }

    private function isDue(Team $team, string $stage): bool
    {
        $sameCycle = $team->renewal_reminder_for_expiry
            && $team->renewal_reminder_for_expiry->equalTo($team->plan_expires_at);
        if (! $sameCycle) {
            return true;
        }

        return self::STAGES[$stage] > (self::STAGES[$team->renewal_reminder_stage] ?? 0);
    }

    private function remind(Team $team, User $owner, string $stage, SmsGateway $sms, WhatsAppSender $whatsapp, TelegramBot $telegram): void
    {
        $lastPayment = BillingPayment::query()
            ->where('team_id', $team->id)
            ->where('status', BillingPayment::STATUS_PAID)
            ->latest('id')
            ->first();
        $interval = $lastPayment?->interval === 'yearly' ? 'yearly' : 'monthly';
        $link = route('billing.checkout', array_filter([
            'team' => $team->id,
            'plan' => $team->plan,
            'interval' => $interval,
            'country' => $lastPayment?->country,
        ]));

        $plan = ucfirst((string) $team->plan);
        $date = $team->plan_expires_at->format('j M Y');
        $when = match ($stage) {
            'd7' => __('expires in 7 days (:date)', ['date' => $date]),
            'd3' => __('expires in 3 days (:date)', ['date' => $date]),
            'd1' => __('expires tomorrow (:date)', ['date' => $date]),
            default => __('has expired'),
        };
        $title = __('Your :plan plan for :team :when', ['plan' => $plan, 'team' => $team->name, 'when' => $when]);
        $body = $stage === 'expired'
            ? __('Your workspace is now on Free plan limits. Nothing has been deleted. Renew to unlock everything again.')
            : __('Plans are prepaid and do not renew automatically. Renew now with Mobile Money or card to avoid interruption.');

        InAppNotification::notify($owner->id, 'billing.renewal', $title, $body, $link);

        try {
            Mail::to($owner->email)->locale($owner->preferredLocale())->send(new SimpleAlertMail(
                subjectLine: $title,
                title: $title,
                body: $body,
                link: $link,
                recipientName: $owner->name,
            ));
        } catch (\Throwable $e) {
            Log::warning('renewal reminder email failed', ['team_id' => $team->id, 'error' => $e->getMessage()]);
        }

        $telegram->sendToUser($owner, "💳 {$title}\n\n{$body}\n\n{$link}");

        if (! in_array($stage, self::PHONE_STAGES, true)) {
            return;
        }
        // Prefer the alert number; fall back to the number they last paid with by Mobile Money.
        $phone = $owner->alert_sms_phone ?: ($lastPayment?->payer_phone ? '+'.ltrim((string) $lastPayment->payer_phone, '+') : null);
        if (! $phone) {
            return;
        }
        // One phone message per stage: WhatsApp when available (richer, often cheaper), else SMS.
        if ($whatsapp->isConfigured() && $whatsapp->sendRenewal($phone, $team->name, $plan, $when, $link)) {
            return;
        }
        if ($sms->isConfigured()) {
            $sms->send($phone, 'sshship: '.$title.'. '.__('Renew').': '.$link);
        }
    }
}
