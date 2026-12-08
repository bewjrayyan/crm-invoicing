<?php

namespace App\Http\Controllers\Admin;

use App\Application\Notifications\NotificationPresentation;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class NotificationController extends Controller
{
    public function index(Request $request, NotificationPresentation $presentation): View
    {
        $data = $request->validate(['status' => ['nullable', 'in:unread,read']]);
        $status = $data['status'] ?? '';
        $query = $this->notifications($request);
        $unreadCount = (clone $query)->where('isread_inline', 0)->count();
        $newCount = (clone $query)->where('isread', 0)->count();
        $notifications = $query->when($status !== '', fn (Builder $query) => $query->where('isread_inline', $status === 'read' ? 1 : 0))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();
        $messages = $notifications->getCollection()->mapWithKeys(fn (object $notification): array => [
            $notification->id => $presentation->forNotification($notification),
        ]);
        $writesEnabled = config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');

        return view('admin.notifications.index', compact('notifications', 'messages', 'unreadCount', 'newCount', 'status', 'writesEnabled'));
    }

    public function read(Request $request, int $notification): RedirectResponse|JsonResponse
    {
        return $this->updateOne($request, $notification, ['isread' => 1, 'isread_inline' => 1]);
    }

    public function readInline(Request $request, int $notification): RedirectResponse|JsonResponse
    {
        return $this->updateOne($request, $notification, ['isread_inline' => 1]);
    }

    public function seen(Request $request): RedirectResponse|JsonResponse
    {
        $this->notifications($request)->where('isread', 0)->update(['isread' => 1]);

        return $this->respond($request, 'New notification indicators cleared.');
    }

    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        $this->notifications($request)->where(function (Builder $query): void {
            $query->where('isread', 0)->orWhere('isread_inline', 0);
        })->update(['isread' => 1, 'isread_inline' => 1]);

        return $this->respond($request, 'All notifications marked as read.');
    }

    /** @param array<string, int> $values */
    private function updateOne(Request $request, int $notification, array $values): RedirectResponse|JsonResponse
    {
        $query = $this->notifications($request)->where('id', $notification);
        abort_unless((clone $query)->exists(), 404);
        $query->update($values);

        return $this->respond($request, 'Notification marked as read.');
    }

    private function notifications(Request $request): Builder
    {
        return DB::connection('legacy')->table('notifications')->where('touserid', $request->user('staff')->getKey());
    }

    private function respond(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('staff.notifications.index')->with('status', $message);
    }
}
