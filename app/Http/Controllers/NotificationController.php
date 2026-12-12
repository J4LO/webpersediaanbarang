<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function feed(Request $request): JsonResponse
    {
        // Background polling must preserve validation feedback for the next page.
        $request->session()->keep(['errors', '_old_input']);
        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'notifications' => $user->notifications()->latest()->limit(8)->get()->map(fn ($n) => $this->present($n)),
        ]);
    }

    public function index(Request $request): View
    {
        $query = $request->user()->notifications()->latest();
        if ($request->query('status') === 'unread') {
            $query->whereNull('read_at');
        }
        if ($request->query('status') === 'read') {
            $query->whereNotNull('read_at');
        }
        if ($request->filled('type')) {
            $query->where('data->type', $request->string('type')->toString());
        }

        return view('notifications.index', ['notifications' => $query->paginate(15)->withQueryString()]);
    }

    public function read(Request $request, DatabaseNotification $notification): JsonResponse|RedirectResponse
    {
        abort_unless($notification->notifiable_id === $request->user()->getKey() && $notification->notifiable_type === $request->user()::class, 404);
        $notification->markAsRead();
        if (! $request->expectsJson()) {
            $url = $notification->data['url'] ?? route('notifications.index');

            return redirect()->to($url);
        }

        return response()->json(['unread' => $request->user()->unreadNotifications()->count(), 'url' => $notification->data['url'] ?? null]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread' => 0]);
    }

    private function present(DatabaseNotification $notification): array
    {
        return $notification->data + ['id' => $notification->id, 'read_at' => $notification->read_at, 'created_human' => $notification->created_at?->diffForHumans()];
    }
}
