<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function index(Request $request): array
    {
        $user = $request->user();
        $page = $user->notifications()->orderByDesc('id')->paginate(20)->through(fn ($notice) => [
            'id' => $notice->id, 'type' => $notice->type, 'data' => $notice->data,
            'read_at' => $notice->read_at, 'created_at' => $notice->created_at,
        ]);
        return ['unread' => $user->unreadNotifications()->count(), ...$page->toArray()];
    }

    public function read(Request $request, string $notification)
    {
        $notice = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $notice->markAsRead();
        return response()->noContent();
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);
        return response()->noContent();
    }
}
