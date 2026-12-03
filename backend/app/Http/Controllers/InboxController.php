<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;
use App\Services\MaintenanceOrders;
use App\Services\MaintenanceReminders;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function index(Request $request): array
    {
        $visible = $this->visible($request->user());
        $unread = (clone $visible)->whereNull('read_at')->count();
        $page = $visible->reorder('created_at', 'desc')->orderByDesc('id')->paginate(20)->through(fn ($notice) => [
            'id' => $notice->id, 'type' => $notice->type, 'data' => $notice->data,
            'read_at' => $notice->read_at, 'created_at' => $notice->created_at,
        ]);
        return ['unread' => $unread, ...$page->toArray()];
    }

    public function read(Request $request, string $notification)
    {
        $notice = $this->visible($request->user())->whereKey($notification)->firstOrFail();
        $notice->markAsRead();
        return response()->noContent();
    }

    public function readAll(Request $request)
    {
        $this->visible($request->user())->whereNull('read_at')->update(['read_at' => now()]);
        return response()->noContent();
    }

    private function visible(User $user): MorphMany
    {
        $notifications = $user->notifications();
        if (!in_array($user->role, ['owner', ...MaintenanceOrders::STAFF_ROLES], true)) {
            return $notifications->where('type', '!=', MaintenanceReminders::TYPE);
        }

        $schedule = Access::scope(MaintenanceReminders::currentSchedules(), $user, 'vehicles.branch_id')->select('orders.id');
        return $notifications->where(fn ($q) => $q->where('type', '!=', MaintenanceReminders::TYPE)
            ->orWhereExists(fn ($delivery) => $delivery->selectRaw('1')->from('maintenance_reminder_deliveries as delivery')
                ->whereColumn('delivery.notification_id', 'notifications.id')->whereIn('delivery.work_order_id', $schedule)));
    }
}
