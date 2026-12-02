<?php

namespace App\Services;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class VehicleTransfers
{
    public const OPEN = ['planned', 'in_transit'];

    public function __construct(private Availability $availability) {}

    public static function open(): Builder
    {
        return DB::table('vehicle_transfers')->whereIn('vehicle_transfers.status', self::OPEN);
    }

    public function plan(User $actor, array $data): object
    {
        $dates = RentalDates::from($data);

        return DB::transaction(function () use ($actor, $data, $dates) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($data['vehicle_id']);
            Access::branch($actor, $vehicle->branch_id);
            $destination = (int) $data['destination_id'];
            abort_if($destination === $vehicle->branch_id, 422, 'Choose a different destination branch.');

            $branches = DB::table('branches')->whereIn('id', [$vehicle->branch_id, $destination])
                ->where('active', true)->orderBy('id')->sharedLock()->get();
            abort_unless($branches->count() === 2, 422, 'Both branches must be active.');
            abort_unless($vehicle->status === 'available', 409, 'The vehicle must be available before planning a transfer.');
            abort_if(self::open()->where('vehicle_id', $vehicle->id)->exists(), 409, 'This vehicle already has an open transfer.');
            abort_if(MaintenanceOrders::open()->where('vehicle_id', $vehicle->id)->exists(), 409, __('autosphere.maintenance_open'));
            $this->availability->expire($vehicle);
            $this->availability->ensure($vehicle, $dates);
            $this->requireFreeAfter($vehicle->id, $dates->start);

            $allocation = DB::table('allocations')->insertGetId([
                'vehicle_id' => $vehicle->id, 'kind' => 'transfer', 'label' => 'To '.$branches->firstWhere('id', $destination)->name,
                'starts_at' => $dates->start, 'ends_at' => $dates->end, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $id = DB::table('vehicle_transfers')->insertGetId([
                'vehicle_id' => $vehicle->id, 'allocation_id' => $allocation,
                'origin_id' => $vehicle->branch_id, 'destination_id' => $destination, 'responsible_id' => $actor->id,
                'planned_departure' => $dates->start, 'planned_arrival' => $dates->end,
                'cost' => $data['cost'], 'currency' => config('autosphere.currency'), 'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($actor, 'transfer.planned', 'transfer', $id, $vehicle->branch_id, ['destination_id' => $destination]);

            return DB::table('vehicle_transfers')->find($id);
        }, 3);
    }

    public function transition(User $actor, int $id, string $next, ?string $condition): object
    {
        $initial = DB::table('vehicle_transfers')->find($id);
        abort_unless($initial, 404);
        $branch = $next === 'arrived' ? $initial->destination_id : $initial->origin_id;
        Access::branch($actor, $branch);

        return DB::transaction(function () use ($actor, $id, $initial, $branch, $next, $condition) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($initial->vehicle_id);
            $transfer = DB::table('vehicle_transfers')->lockForUpdate()->find($id);
            $requiredStatus = $next === 'arrived' ? 'in_transit' : 'planned';
            abort_unless($transfer->status === $requiredStatus, 409, 'This transfer action is unavailable.');
            $updates = ['status' => $next, 'updated_at' => now()];
            if ($next === 'in_transit') {
                abort_unless($vehicle->status === 'available' && $vehicle->branch_id === $transfer->origin_id,
                    409, 'The vehicle must be available at its origin before departure.');
                $this->availability->expire($vehicle);
                $this->requireFreeAfter($vehicle->id, now(), $transfer->allocation_id);
                $vehicle->update(['status' => 'in_transit']);
                $updates['departed_at'] = now();
            } elseif ($next === 'arrived') {
                abort_unless($vehicle->status === 'in_transit', 409, 'The vehicle must be in transit before arrival.');
                $vehicle->update(['branch_id' => $transfer->destination_id, 'status' => 'cleaning']);
                $updates += ['arrived_at' => now(), 'condition' => $condition];
            }

            if ($next !== 'in_transit') {
                $updates['allocation_id'] = null;
            }
            DB::table('vehicle_transfers')->where('id', $id)->update($updates);
            if ($next !== 'in_transit') {
                DB::table('allocations')->where('id', $transfer->allocation_id)->delete();
            }
            Audit::record($actor, 'transfer.'.$next, 'transfer', $id, $branch,
                ['vehicle_id' => $vehicle->id, 'origin_id' => $transfer->origin_id, 'destination_id' => $transfer->destination_id]);

            return DB::table('vehicle_transfers')->find($id);
        }, 3);
    }

    private function requireFreeAfter(int $vehicleId, \DateTimeInterface $time, ?int $allocation = null): void
    {
        abort_if(DB::table('allocations')->where('vehicle_id', $vehicleId)->where('ends_at', '>', $time)
            ->when($allocation, fn (Builder $query) => $query->where('id', '!=', $allocation))->exists(),
            409, 'Resolve reservations, test drives, and fleet blocks before moving this vehicle.');
    }
}
