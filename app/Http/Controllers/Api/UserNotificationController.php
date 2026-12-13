<?php

namespace App\Http\Controllers\Api;

use App\Helpers\LangHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserNotificationResource;
use App\Models\UserNotification;
use App\Utils\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserNotificationController extends Controller
{
    /**
     * List the authenticated user's notifications (newest first, 20 per page).
     */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $paginator = UserNotification::forUser($userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        $unreadCount = UserNotification::forUser($userId)
            ->unread()
            ->count();

        return ApiResponse::success(LangHelper::msg('user_notifications_fetched'), [
            'items' => UserNotificationResource::collection($paginator->items())->resolve($request),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'unread_count' => $unreadCount,
        ]);
    }

    /**
     * Get the authenticated user's unread notifications count.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $count = UserNotification::forUser($request->user()->id)
            ->unread()
            ->count();

        return ApiResponse::success(LangHelper::msg('user_notifications_unread_count_fetched'), [
            'count' => $count,
        ]);
    }

    /**
     * Mark a single notification belonging to the authenticated user as read.
     */
    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $notification = UserNotification::forUser($request->user()->id)->find($id);

        if (!$notification) {
            return ApiResponse::send(Response::HTTP_NOT_FOUND, LangHelper::msg('user_notification_not_found'));
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
            $notification->refresh();
        }

        return ApiResponse::success(
            LangHelper::msg('user_notification_marked_read'),
            new UserNotificationResource($notification)
        );
    }

    /**
     * Mark all of the authenticated user's unread notifications as read.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        UserNotification::forUser($request->user()->id)
            ->unread()
            ->update(['read_at' => now()]);

        return ApiResponse::success(LangHelper::msg('user_notifications_marked_all_read'), [
            'count' => 0,
        ]);
    }

    /**
     * Delete a single notification belonging to the authenticated user.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $notification = UserNotification::forUser($request->user()->id)->find($id);

        if (!$notification) {
            return ApiResponse::send(Response::HTTP_NOT_FOUND, LangHelper::msg('user_notification_not_found'));
        }

        $notification->delete();

        return ApiResponse::success(LangHelper::msg('user_notification_deleted'), null);
    }

    /**
     * Delete all notifications belonging to the authenticated user.
     */
    public function destroyAll(Request $request): JsonResponse
    {
        UserNotification::forUser($request->user()->id)->delete();

        return ApiResponse::success(LangHelper::msg('user_notifications_deleted'), null);
    }
}
