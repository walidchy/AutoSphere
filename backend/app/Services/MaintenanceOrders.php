<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MaintenanceOrders
{
    public const STAFF_ROLES = ['fleet_manager', 'branch_manager'];

    public const KINDS = ['service', 'repair', 'oil', 'tires', 'battery', 'bicycle', 'inspection', 'cleaning', 'accident', 'insurance'];

    public const ELIGIBLE_STATES = ['available', 'cleaning', 'maintenance'];

    public const STATUS = ['planned', 'in_progress', 'completed', 'cancelled'];

    public function __construct(private Availability $availability) {}

    public static function open(): Builder
    {
        return DB::table('maintenance_work_orders')->whereIn('status', ['planned', 'in_progress']);
    }

    public function plan(User $actor, array $data): object
    {
        $dates = RentalDates::from($data);

        return DB::transaction(function () use ($actor, $data, $dates) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($data['vehicle_id']);
            Access::branch($actor, $vehicle->branch_id);
            abort_unless(Branch::whereKey($vehicle->branch_id)->where('active', true)->sharedLock()->first(), 422, __('autosphere.maintenance_branch'));
            abort_unless(in_array($vehicle->status, [...self::ELIGIBLE_STATES, 'rented'], true), 409, __('autosphere.maintenance_vehicle'));
            abort_if(VehicleTransfers::open()->where('vehicle_id', $vehicle->id)->exists(), 409, __('autosphere.maintenance_transfer'));
            $this->availability->expire($vehicle);
            $this->availability->ensure($vehicle, $dates);

            $now = now();
            $allocation = DB::table('allocations')->insertGetId([
                'vehicle_id' => $vehicle->id, 'kind' => 'maintenance', 'label' => $data['title'],
                'starts_at' => $dates->start, 'ends_at' => $dates->end, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $id = DB::table('maintenance_work_orders')->insertGetId([
                'vehicle_id' => $vehicle->id, 'branch_id' => $vehicle->branch_id, 'allocation_id' => $allocation, 'created_by' => $actor->id,
                'kind' => $data['kind'], 'title' => $data['title'], 'provider' => $data['provider'] ?? null,
                'planned_start' => $dates->start, 'planned_end' => $dates->end, 'currency' => config('autosphere.currency'),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            Audit::record($actor, 'maintenance.planned', 'maintenance', $id, $vehicle->branch_id);

            return DB::table('maintenance_work_orders')->find($id);
        }, 3);
    }

    public function transition(User $actor, int $id, array $data): object
    {
        $initial = DB::table('maintenance_work_orders')->find($id);
        abort_unless($initial, 404);
        Access::branch($actor, $initial->branch_id);

        return DB::transaction(function () use ($actor, $id, $initial, $data) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($initial->vehicle_id);
            $order = DB::table('maintenance_work_orders')->lockForUpdate()->find($id);
            $next = $data['status'];
            if ($next === $order->status) {
                return $order;
            }
            $required = $next === 'completed' ? 'in_progress' : 'planned';
            abort_unless($order->status === $required, 409, __('autosphere.maintenance_transition'));
            $now = CarbonImmutable::now();
            $updates = ['status' => $next, 'updated_at' => $now];

            if ($next === 'in_progress') {
                $this->start($vehicle, $order, $now);
                $updates['started_at'] = $now;
            } else {
                if ($next === 'completed') {
                    $updates += $this->release($actor, $vehicle, $order, $data, $now);
                }
                $updates += ['closed_at' => $now, 'closure_notes' => $data['closure_notes'], 'allocation_id' => null];
            }

            DB::table('maintenance_work_orders')->where('id', $id)->update($updates);
            if ($next !== 'in_progress') {
                DB::table('allocations')->where('id', $order->allocation_id)->delete();
            }
            Audit::record($actor, 'maintenance.'.$next, 'maintenance', $id, $order->branch_id);

            return DB::table('maintenance_work_orders')->find($id);
        }, 3);
    }

    private function start(Vehicle $vehicle, object $order, CarbonImmutable $now): void
    {
        abort_unless($vehicle->branch_id === $order->branch_id && in_array($vehicle->status, self::ELIGIBLE_STATES, true),
            409, __('autosphere.maintenance_vehicle'));
        abort_if($now->greaterThanOrEqualTo(CarbonImmutable::parse($order->planned_end)), 409, __('autosphere.maintenance_window'));
        abort_if(self::open()->where('vehicle_id', $vehicle->id)->where('status', 'in_progress')->exists(), 409, __('autosphere.maintenance_open'));

        $planned = CarbonImmutable::parse($order->planned_start);
        if ($now->lessThan($planned)) {
            $this->availability->expire($vehicle);
            abort_if(DB::table('allocations')->where('vehicle_id', $vehicle->id)->where('id', '!=', $order->allocation_id)
                ->where('starts_at', '<', $planned)->where('ends_at', '>', $now)->exists(), 409, __('autosphere.maintenance_early'));
            DB::table('allocations')->where('id', $order->allocation_id)->update(['starts_at' => $now, 'updated_at' => $now]);
        }
        $vehicle->update(['status' => 'maintenance']);
    }

    private function release(User $actor, Vehicle $vehicle, object $order, array $data, CarbonImmutable $now): array
    {
        abort_unless($vehicle->branch_id === $order->branch_id && $vehicle->status === 'maintenance', 409, __('autosphere.maintenance_vehicle'));
        $mileage = (int) $data['completed_mileage'];
        if ($mileage < $vehicle->mileage) {
            throw ValidationException::withMessages(['completed_mileage' => __('autosphere.maintenance_odometer')]);
        }
        if (isset($data['next_service_mileage']) && (int) $data['next_service_mileage'] <= $mileage) {
            throw ValidationException::withMessages(['next_service_mileage' => __('autosphere.maintenance_next_mileage')]);
        }
        if (isset($data['next_service_on']) && $data['next_service_on'] <= $now->setTimezone(config('autosphere.timezone'))->toDateString()) {
            throw ValidationException::withMessages(['next_service_on' => __('autosphere.maintenance_next_date')]);
        }
        $vehicle->update(['status' => 'available', 'mileage' => $mileage]);

        return [
            'released_by' => $actor->id, 'completed_mileage' => $mileage,
            'parts_cost' => $data['parts_cost'], 'labor_cost' => $data['labor_cost'],
            'next_service_on' => $data['next_service_on'] ?? null, 'next_service_mileage' => $data['next_service_mileage'] ?? null,
        ];
    }
}
