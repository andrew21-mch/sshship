<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\InAppNotification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Notification poll endpoint — returns JSON instantly and closes.
     * The frontend polls this every 30 s via setInterval instead of SSE,
     * so no long-lived connection ever blocks the PHP dev server.
     */
    public function feed(Request $request)
    {
        $user = $request->user();

        $unread = InAppNotification::where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        $notifications = InAppNotification::where('user_id', $user->id)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn ($n) => [
                'id'    => $n->id,
                'type'  => $n->type,
                'title' => $n->title,
                'body'  => $n->body,
                'link'  => $n->link,
                'read'  => $n->isRead(),
                'time'  => $n->created_at->diffForHumans(),
            ]);

        return response()->json(compact('unread', 'notifications'));
    }

    /** Mark one notification as read */
    public function markRead(Request $request, int $id)
    {
        InAppNotification::where('user_id', $request->user()->id)
            ->where('id', $id)
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** Mark all notifications as read */
    public function markAllRead(Request $request)
    {
        InAppNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
