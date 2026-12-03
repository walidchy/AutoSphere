<?php

namespace App\Services;

use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MaintenanceReminders
{
    public const TYPE = 'maintenance_reminder';

    public static function currentSchedules(): Builder
    {
        return DB::table('maintenance_work_orders as orders')
            ->join('vehicles', 'vehicles.id', '=', 'orders.vehicle_id')
            ->join('branches as current_branch', 'current_branch.id', '=', 'vehicles.branch_id')
            ->where('orders.status', 'completed')
            ->where('current_branch.active', true)
            ->whereNotIn('vehicles.status', ['archived', 'sold', 'in_transit'])
            ->where(fn (Builder $q) => $q->whereNotNull('orders.next_service_on')->orWhereNotNull('orders.next_service_mileage'))
            ->whereNotExists(fn (Builder $newer) => $newer->selectRaw('1')->from('maintenance_work_orders as newer')
                ->whereColumn('newer.vehicle_id', 'orders.vehicle_id')->whereColumn('newer.kind', 'orders.kind')->where('newer.status', 'completed')
                ->whereRaw('(newer.closed_at, newer.id) > (orders.closed_at, orders.id)'));
    }

    public function send(): int
    {
        $today = CarbonImmutable::now(config('autosphere.timezone'))->startOfDay();
        $dateLimit = $today->addDays(max(0, (int) config('autosphere.maintenance_notice_days')))->toDateString();
        $mileageNotice = max(0, (int) config('autosphere.maintenance_notice_km'));
        $sent = 0;
        self::currentSchedules()->select('orders.id', 'orders.vehicle_id')
            ->where(fn (Builder $q) => $q->where('orders.next_service_on', '<=', $dateLimit)
                ->orWhereRaw('orders.next_service_mileage <= vehicles.mileage + ?', [$mileageNotice]))
            ->chunkById(100, function ($orders) use (&$sent, $today, $dateLimit, $mileageNotice) {
                foreach ($orders as $order) {
                    $sent += DB::transaction(fn () => $this->sendForOrder($order, $today->toDateString(), $dateLimit, $mileageNotice), 3);
                }
            }, 'orders.id', 'id');

        return $sent;
    }

    private function sendForOrder(object $candidate, string $today, string $dateLimit, int $mileageNotice): int
    {
        $vehicle = Vehicle::lockForUpdate()->find($candidate->vehicle_id);
        if (!$vehicle) {
            return 0;
        }
        $order = self::currentSchedules()->where('orders.id', $candidate->id)
            ->select('orders.id', 'orders.kind', 'orders.next_service_on', 'orders.next_service_mileage')->first();
        if (!$order) {
            return 0;
        }
        $date = $order->next_service_on;
        $mileage = $order->next_service_mileage;
        $due = ($date !== null && $date <= $today) || ($mileage !== null && $mileage <= $vehicle->mileage);
        if (!$due && !($date !== null && $date <= $dateLimit) && !($mileage !== null && $mileage <= $vehicle->mileage + $mileageNotice)) {
            return 0;
        }
        $stage = $due ? 'due' : 'upcoming';
        $recipients = User::query()->where('active', true)
            ->where(fn ($q) => $q->where('role', 'owner')
                ->orWhere(fn ($branch) => $branch->whereIn('role', MaintenanceOrders::STAFF_ROLES)->where('branch_id', $vehicle->branch_id)))
            ->whereNotExists(fn ($delivery) => $delivery->selectRaw('1')->from('maintenance_reminder_deliveries as delivery')
                ->whereColumn('delivery.user_id', 'users.id')->where('delivery.work_order_id', $order->id)
                ->whereIn('delivery.stage', $due ? ['due'] : ['upcoming', 'due']))
            ->pluck('id');
        $now = now();
        $data = json_encode([
            'section' => 'maintenance', 'id' => $vehicle->id, 'reference' => $vehicle->reference,
            'kind' => $order->kind, 'stage' => $stage, 'next_service_on' => $date, 'next_service_mileage' => $mileage,
        ], JSON_THROW_ON_ERROR);
        $sent = 0;
        foreach ($recipients as $userId) {
            $notificationId = Str::uuid()->toString();
            $inserted = DB::table('maintenance_reminder_deliveries')->insertOrIgnore([
                'work_order_id' => $order->id, 'user_id' => $userId, 'stage' => $stage, 'notification_id' => $notificationId, 'created_at' => $now,
            ]);
            if ($inserted) {
                DB::table('notifications')->insert([
                    'id' => $notificationId, 'type' => self::TYPE, 'notifiable_type' => (new User())->getMorphClass(),
                    'notifiable_id' => $userId, 'data' => $data, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $sent++;
            }
        }

        return $sent;
    }
}
