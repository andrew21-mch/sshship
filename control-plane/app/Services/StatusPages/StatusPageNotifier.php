<?php

namespace App\Services\StatusPages;

use App\Models\StatusPage;
use App\Models\StatusPageIncident;
use App\Models\StatusPageIncidentUpdate;
use App\Models\StatusPageMaintenance;
use App\Models\StatusPageSubscriber;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class StatusPageNotifier
{
    public function notifyIncidentUpdate(StatusPage $page, StatusPageIncident $incident, StatusPageIncidentUpdate $update): void
    {
        if (! $update->notify_subscribers) {
            return;
        }

        $subject = "[{$page->name}] {$incident->title} — {$update->status}";
        $body = $update->body."\n\nStatus: {$update->status}\nImpact: {$incident->impact}\n"
            ."View: ".$this->publicUrl($page);

        $this->mailSubscribers($page, $subject, $body);
        $update->forceFill(['notified_at' => now()])->save();
    }

    public function notifyMaintenance(StatusPage $page, StatusPageMaintenance $maintenance): void
    {
        if (! $maintenance->notify_subscribers || $maintenance->notified_at) {
            return;
        }

        $subject = "[{$page->name}] Scheduled maintenance: {$maintenance->title}";
        $body = trim((string) $maintenance->body)."\n\n"
            .'Starts: '.$maintenance->starts_at->toDayDateTimeString()."\n"
            .'Ends: '.$maintenance->ends_at->toDayDateTimeString()."\n"
            .'View: '.$this->publicUrl($page);

        $this->mailSubscribers($page, $subject, $body);
        $maintenance->forceFill(['notified_at' => now()])->save();
    }

    public function publicUrl(StatusPage $page): string
    {
        $url = url('/status/'.$page->slug);
        if (! $page->is_public && $page->access_token) {
            $url .= '?token='.$page->access_token;
        }

        return $url;
    }

    private function mailSubscribers(StatusPage $page, string $subject, string $body): void
    {
        $subs = StatusPageSubscriber::query()
            ->where('status_page_id', $page->id)
            ->whereNotNull('confirmed_at')
            ->get();

        foreach ($subs as $sub) {
            try {
                $unsub = url('/status/'.$page->slug.'/unsubscribe/'.$sub->unsubscribe_token);
                Mail::raw($body."\n\nUnsubscribe: {$unsub}", function ($message) use ($sub, $subject) {
                    $message->to($sub->email)->subject($subject);
                });
            } catch (\Throwable $e) {
                Log::warning('Status page subscriber mail failed', [
                    'email' => $sub->email,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function createSubscriber(StatusPage $page, string $email): StatusPageSubscriber
    {
        $email = strtolower(trim($email));
        $existing = StatusPageSubscriber::query()
            ->where('status_page_id', $page->id)
            ->where('email', $email)
            ->first();

        if ($existing) {
            return $existing;
        }

        $sub = StatusPageSubscriber::query()->create([
            'status_page_id' => $page->id,
            'email' => $email,
            'confirm_token' => Str::random(48),
            'confirmed_at' => null,
            'unsubscribe_token' => Str::random(48),
        ]);

        try {
            $confirm = url('/status/'.$page->slug.'/confirm/'.$sub->confirm_token);
            Mail::raw(
                "Confirm your subscription to {$page->name} status updates:\n{$confirm}\n",
                function ($message) use ($sub, $page) {
                    $message->to($sub->email)->subject("Confirm subscription: {$page->name}");
                }
            );
        } catch (\Throwable $e) {
            Log::warning('Status page confirm mail failed', ['error' => $e->getMessage()]);
        }

        return $sub;
    }
}
