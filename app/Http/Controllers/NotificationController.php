<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReadNotificationRequest;
use App\Http\Resources\NotificationResource;
use App\Notifications\SongAddedNotification;
use App\Notifications\SongReviewNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($response = $this->adminError()) {
            return $response;
        }

        $admin = Auth::user();
        $notificationTypes = $this->songNotificationTypes();
        $notifications = $admin->notifications()
            ->whereIn('type', $notificationTypes)
            ->latest()
            ->limit(20)
            ->get();

        return response()->json([
            'notifications' => NotificationResource::collection($notifications)->resolve($request),
            'unread_count' => $admin->unreadNotifications()
                ->whereIn('type', $notificationTypes)
                ->count(),
        ]);
    }

    public function read(ReadNotificationRequest $request): JsonResponse
    {
        $notification = Auth::user()->notifications()
            ->whereIn('type', $this->songNotificationTypes())
            ->find($request->validated('id'));
        if (! $notification) {
            return response()->json(['error' => 'Notifikasi tidak ditemukan.'], 404);
        }

        $notification->markAsRead();

        return response()->json(['message' => 'Notifikasi ditandai sudah dibaca.']);
    }

    public function readAll(): JsonResponse
    {
        if ($response = $this->adminError()) {
            return $response;
        }

        $updated = Auth::user()->unreadNotifications()
            ->whereIn('type', $this->songNotificationTypes())
            ->update([
                'read_at' => now(),
                'updated_at' => now(),
            ]);

        return response()->json(['updated' => $updated]);
    }

    /**
     * @return array<int, class-string>
     */
    private function songNotificationTypes(): array
    {
        return [
            SongAddedNotification::class,
            SongReviewNotification::class,
        ];
    }

    private function adminError(): ?JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'Silakan login terlebih dahulu.'], 401);
        }
        if (Auth::user()->role !== 'admin') {
            return response()->json(['error' => 'Akses khusus administrator.'], 403);
        }

        return null;
    }
}
