<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Vehicle;
use App\Services\Access;
use App\Services\Audit;
use App\Services\Availability;
use App\Services\MaintenanceOrders;
use App\Services\RentalDates;
use App\Services\VehicleTransfers;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FleetController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $filters = $request->validate([
            'vehicle' => 'sometimes|integer|min:1',
            'q' => 'nullable|string|max:80',
            'branch' => 'nullable|integer|min:1',
        ]);
        $search = trim($filters['q'] ?? '');

        return Access::scope(Vehicle::query(), $actor)
            ->when($filters['vehicle'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when($filters['branch'] ?? null, fn ($query, $branch) => $query->where('branch_id', $branch))
            ->when($search !== '', function ($query) use ($search) {
                $pattern = '%'.addcslashes($search, '\\%_').'%';
                $query->where(fn ($match) => $match
                    ->whereLike('reference', $pattern)
                    ->orWhereLike(DB::raw("concat_ws(' ', brand, model)"), $pattern));
            })
            ->orderBy('id')
            ->paginate(30);
    }

    public function save(Request $request, ?Vehicle $vehicle = null)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $data = $request->validate([
            'branch_id' => 'required|integer|exists:branches,id', 'category_id' => 'required|integer|exists:categories,id',
            'reference' => ['required', 'string', 'max:40', \Illuminate\Validation\Rule::unique('vehicles')->ignore($vehicle?->id)],
            'slug' => ['required', 'alpha_dash:ascii', 'max:100', \Illuminate\Validation\Rule::unique('vehicles')->ignore($vehicle?->id)],
            'brand' => 'required|string|max:80', 'model' => 'required|string|max:80', 'year' => 'required|integer|min:1900|max:2100',
            'condition' => 'required|in:new,used', 'transmission' => 'nullable|string|max:40', 'fuel' => 'nullable|string|max:40',
            'seats' => 'nullable|integer|min:1|max:100', 'mileage' => 'required|integer|min:0|max:3000000',
            'daily_rate' => 'required_with:hourly_rate|nullable|integer|min:1|max:100000000',
            'hourly_rate' => 'nullable|integer|min:1|max:100000000', 'weekly_rate' => 'nullable|integer|min:1|max:100000000',
            'monthly_rate' => 'nullable|integer|min:1|max:100000000', 'sale_price' => 'nullable|integer|min:1|max:1000000000',
            'deposit' => 'required|integer|min:0|max:100000000', 'buffer_minutes' => 'required|integer|min:0|max:1440',
            'published' => 'required|boolean', 'featured' => 'required|boolean',
            'image' => ['nullable', 'string', 'max:300', 'regex:~^(?:/images/(?:[a-z0-9-]+/)?[a-zA-Z0-9._-]+|https://[^\s]+)$~D'],
            'description' => 'nullable|string|max:4000', 'internal_notes' => 'nullable|string|max:4000',
        ]);
        Access::branch($actor, (int) $data['branch_id']);
        return DB::transaction(function () use ($actor, $vehicle, $data) {
            if ($vehicle?->exists) {
                $vehicle = Vehicle::lockForUpdate()->findOrFail($vehicle->id);
                Access::branch($actor, $vehicle->branch_id);
                abort_if(in_array($vehicle->status, ['sold', 'sale_reserved', 'rented', 'inspection', 'archived', 'in_transit', \App\Services\RentalTransport::OUTBOUND], true),
                    409, 'Complete the active vehicle workflow before changing inventory details.');
                if ($vehicle->branch_id !== (int) $data['branch_id']) {
                    abort_if(MaintenanceOrders::open()->where('vehicle_id', $vehicle->id)->exists(), 409, __('autosphere.maintenance_open'));
                    abort_if(VehicleTransfers::open()->where('vehicle_id', $vehicle->id)->exists(), 409, 'Complete or cancel this vehicle’s branch transfer first.');
                    abort_if(DB::table('allocations')->where('vehicle_id', $vehicle->id)->where('ends_at', '>', now())->exists(),
                        409, 'Resolve future vehicle commitments before changing branches.');
                }
                if (array_key_exists('daily_rate', $data) && $data['daily_rate'] === null) {
                    $data['hourly_rate'] = null;
                }
                $vehicle->update($data);
            } else {
                $vehicle = Vehicle::create($data);
            }
            Audit::record($actor, 'fleet.saved', 'vehicle', $vehicle->id, $vehicle->branch_id);
            return $vehicle;
        }, 3);
    }

    public function status(Request $request, Vehicle $vehicle)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $status = $request->validate(['status' => 'required|in:available,maintenance,cleaning,archived'])['status'];
        return DB::transaction(function () use ($actor, $vehicle, $status) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($vehicle->id);
            Access::branch($actor, $vehicle->branch_id);
            abort_if(in_array($vehicle->status, ['rented', 'inspection', 'sold', 'sale_reserved', 'in_transit', \App\Services\RentalTransport::OUTBOUND], true), 409, 'Complete the active vehicle workflow first.');
            abort_if(MaintenanceOrders::open()->where('vehicle_id', $vehicle->id)
                ->when($status !== 'archived', fn ($query) => $query->where('status', 'in_progress'))->exists(), 409, __('autosphere.maintenance_open'));
            if (in_array($status, ['maintenance', 'archived'], true)) {
                abort_if(VehicleTransfers::open()->where('vehicle_id', $vehicle->id)->exists(), 409, 'Complete or cancel this vehicle’s branch transfer first.');
                abort_if(DB::table('allocations')->where('vehicle_id', $vehicle->id)->where('ends_at', '>', now())
                    ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists(),
                    409, 'Resolve future vehicle commitments first.');
            }
            $vehicle->update(['status' => $status, 'published' => $status === 'archived' ? false : $vehicle->published]);
            Audit::record($actor, 'fleet.'.$status, 'vehicle', $vehicle->id, $vehicle->branch_id);
            return $vehicle;
        }, 3);
    }

    public function calendar(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager', 'rental_agent', 'sales_agent']);
        $data = $request->validate([
            'day' => 'sometimes|date_format:Y-m-d', 'days' => 'sometimes|in:1,7,30',
            'branch' => 'sometimes|integer|min:1', 'category' => 'sometimes|integer|min:1',
            'allocation' => 'sometimes|integer|min:1',
        ]);
        if (isset($data['branch'])) {
            Access::branch($actor, (int) $data['branch']);
        }
        $range = null;
        $from = CarbonImmutable::now()->subDay();
        $to = CarbonImmutable::now()->addDays(90);
        if (isset($data['days'])) {
            $timezone = config('autosphere.timezone');
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $data['day'] ?? now($timezone)->toDateString(), $timezone);
            $from = $day->utc();
            $to = $day->addDays((int) $data['days'])->utc();
            $slots = (int) $data['days'] === 1
                ? array_map(fn ($hour) => $day->addHours($hour * 2), range(0, 11))
                : array_map(fn ($offset) => $day->addDays($offset), range(0, (int) $data['days'] - 1));
            $range = [
                'start' => $from->toISOString(), 'end' => $to->toISOString(),
                'slots' => array_map(fn ($slot) => ['time' => $slot->toISOString(),
                    'label' => $slot->format((int) $data['days'] === 1 ? 'H:i' : 'D j')], $slots),
            ];
        }
        $query = DB::table('allocations')->join('vehicles', 'vehicles.id', '=', 'allocations.vehicle_id')
            ->leftJoin('maintenance_work_orders as maintenance', 'maintenance.allocation_id', '=', 'allocations.id')
            ->select('allocations.id', 'allocations.kind', 'allocations.starts_at', 'allocations.ends_at', 'allocations.label',
                'vehicles.brand', 'vehicles.model', 'vehicles.reference', 'vehicles.branch_id', 'maintenance.id as work_order_id', 'vehicles.id as vehicle_id')
            ->where(fn ($query) => $query->whereNull('allocations.expires_at')->orWhere('allocations.expires_at', '>', now()));
        if (isset($data['allocation'])) {
            $query->where('allocations.id', $data['allocation']);
        } else {
            $query->where('allocations.ends_at', '>', $from)->where('allocations.starts_at', '<', $to);
        }
        foreach (['branch' => 'vehicles.branch_id', 'category' => 'vehicles.category_id'] as $filter => $column) {
            if (isset($data[$filter])) {
                $query->where($column, $data[$filter]);
            }
        }
        return ['range' => $range, ...Access::scope($query, $actor, 'vehicles.branch_id')
            ->orderBy('allocations.starts_at')->orderBy('allocations.id')->paginate(35)->toArray()];
    }

    public function block(Request $request, Vehicle $vehicle, Availability $availability)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $data = $request->validate([
            'kind' => 'required|in:maintenance,blocked', 'label' => 'required|string|max:150',
            'starts_at' => 'required|string|size:16', 'ends_at' => 'required|string|size:16',
        ]);
        $dates = RentalDates::from($data);
        return DB::transaction(function () use ($actor, $data, $dates, $vehicle, $availability) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($vehicle->id);
            Access::branch($actor, $vehicle->branch_id);
            abort_if(in_array($vehicle->status, ['archived', 'sold', 'sale_reserved', 'in_transit', \App\Services\RentalTransport::OUTBOUND], true), 409);
            $availability->expire($vehicle);
            $availability->ensure($vehicle, $dates);
            $id = DB::table('allocations')->insertGetId([
                'vehicle_id' => $vehicle->id, 'kind' => $data['kind'], 'label' => $data['label'],
                'starts_at' => $dates->start, 'ends_at' => $dates->end, 'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($actor, 'fleet.blocked', 'allocation', $id, $vehicle->branch_id);
            return response()->json(['id' => $id], 201);
        }, 3);
    }

    public function unblock(Request $request, int $allocation)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $block = DB::table('allocations')->whereIn('kind', ['maintenance', 'blocked'])->find($allocation);
        abort_unless($block, 404);
        return DB::transaction(function () use ($actor, $block) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($block->vehicle_id);
            Access::branch($actor, $vehicle->branch_id);
            abort_if(MaintenanceOrders::open()->where('allocation_id', $block->id)->exists(), 409, __('autosphere.maintenance_calendar'));
            if (DB::table('allocations')->where('id', $block->id)->delete()) {
                Audit::record($actor, 'fleet.unblocked', 'allocation', $block->id, $vehicle->branch_id);
            }
            return response()->noContent();
        }, 3);
    }
}
