<?php
namespace App\Http\Controllers\Core;
use App\Http\Controllers\Controller;
use App\Support\NotificationPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
class NotificationController extends Controller {
    public function index(Request $request) {
        $user = Auth::user();
        $offset = max(0, (int) $request->input('offset', 0));
        $limit = min(30, max(1, (int) $request->input('limit', 10)));
        $totalCount = $user->getNotificationsQuery()->count();
        $unreadCount = $user->getUnreadNotificationsQuery()->count();
        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            $items = $user->getNotificationsQuery()->latest()->skip($offset)->take($limit)->get();
            $notifications = NotificationPresenter::presentCollection($items, $user);
            $hasMore = $totalCount > ($offset + count($notifications));
            return response()->json(['notifications' => $notifications, 'has_more' => $hasMore, 'total_count' => $totalCount, 'unread_count' => $unreadCount]);
        }
        $initialItems = $user->getNotificationsQuery()->latest()->take(30)->get();
        return Inertia::render('Consumer/Buyer/Notifications', ['notifications' => NotificationPresenter::presentCollection($initialItems, $user), 'unreadNotificationCount' => $unreadCount]);
    }
    public function markAsRead(Request $request, string $id) {
        $user = Auth::user();
        $user->markWorkspaceNotificationAsRead($id);
        if ($request->wantsJson() && !$request->header('X-Inertia')) { return response()->json(['success' => true, 'unread_count' => $user->getUnreadNotificationsQuery()->count()]); }
        return back();
    }
    public function markAllAsRead(Request $request) {
        $user = Auth::user();
        $user->markAllWorkspaceNotificationsAsRead();
        if ($request->wantsJson() && !$request->header('X-Inertia')) { return response()->json(['success' => true, 'unread_count' => 0]); }
        return back();
    }
    public function markAsUnread(Request $request, string $id) {
        $user = Auth::user();
        $user->markWorkspaceNotificationAsUnread($id);
        if ($request->wantsJson() && !$request->header('X-Inertia')) { return response()->json(['success' => true, 'unread_count' => $user->getUnreadNotificationsQuery()->count()]); }
        return back();
    }
    public function destroy(Request $request, string $id) {
        $user = Auth::user();
        $user->deleteWorkspaceNotification($id);
        if ($request->wantsJson() && !$request->header('X-Inertia')) { return response()->json(['success' => true, 'unread_count' => $user->getUnreadNotificationsQuery()->count()]); }
        return back();
    }
    public function destroyAll(Request $request) {
        $user = Auth::user();
        $user->deleteAllWorkspaceNotifications();
        if ($request->wantsJson() && !$request->header('X-Inertia')) { return response()->json(['success' => true, 'unread_count' => 0]); }
        return back();
    }
}
