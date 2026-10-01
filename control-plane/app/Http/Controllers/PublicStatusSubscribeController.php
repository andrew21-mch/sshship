<?php

namespace App\Http\Controllers;

use App\Models\StatusPage;
use App\Models\StatusPageSubscriber;
use App\Services\StatusPages\StatusPageNotifier;
use Illuminate\Http\Request;

class PublicStatusSubscribeController extends Controller
{
    public function subscribe(Request $request, string $slug, StatusPageNotifier $notifier)
    {
        $page = StatusPage::query()->where('slug', $slug)->firstOrFail();
        if (! $page->is_public) {
            $token = (string) $request->query('token', '');
            abort_if($token === '' || $token !== (string) $page->access_token, 404);
        }

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $notifier->createSubscriber($page, $data['email']);

        return redirect()
            ->route('status.show', ['slug' => $page->slug])
            ->with('status', 'Check your email to confirm the subscription.');
    }

    public function confirm(string $slug, string $token)
    {
        $page = StatusPage::query()->where('slug', $slug)->firstOrFail();
        $sub = StatusPageSubscriber::query()
            ->where('status_page_id', $page->id)
            ->where('confirm_token', $token)
            ->firstOrFail();

        $sub->forceFill([
            'confirmed_at' => $sub->confirmed_at ?? now(),
            'confirm_token' => null,
        ])->save();

        return redirect()
            ->route('status.show', ['slug' => $page->slug])
            ->with('status', 'Subscription confirmed. You will receive incident updates.');
    }

    public function unsubscribe(string $slug, string $token)
    {
        $page = StatusPage::query()->where('slug', $slug)->firstOrFail();
        StatusPageSubscriber::query()
            ->where('status_page_id', $page->id)
            ->where('unsubscribe_token', $token)
            ->delete();

        return redirect()
            ->route('status.show', ['slug' => $page->slug])
            ->with('status', 'You have been unsubscribed.');
    }
}
