<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\ListNotificationsRequest;
use App\Http\Resources\NotificationResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The user's own notifications.
 */
class NotificationController extends Controller
{
    public function index(ListNotificationsRequest $request, #[CurrentUser] User $user): AnonymousResourceCollection
    {
        $notifications = $request->paginate($request->applyFilters($user->notifications()->reorder()->getQuery()));

        return NotificationResource::collection($notifications)->additional(['unread_count' => $user->unreadNotifications()->count()]);
    }

    public function read(string $id, #[CurrentUser] User $user): Response
    {
        $user->notifications()->findOrFail($id)->markAsRead();

        return response()->noContent();
    }

    public function readAll(#[CurrentUser] User $user): Response
    {
        $user->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }
}
