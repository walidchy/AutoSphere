<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class Availability
{
    public const OUT = ['checked_out', 'active_rental', 'extension_requested', 'overdue'];

    public const COMMITTED = ['pending_confirmation', 'confirmed', 'ready_for_pickup', ...self::OUT];

    public function available(Builder $vehicles, RentalDates $dates, ?int $returnBranch = null, ?int $exceptBooking = null): Builder
    {
        return $vehicles->whereNotExists(function ($query) use ($dates, $returnBranch, $exceptBooking) {
            $query->selectRaw('1')->from('allocations')
                ->leftJoin('bookings', 'bookings.id', '=', 'allocations.booking_id')
                ->whereColumn('allocations.vehicle_id', 'vehicles.id')
                ->when($exceptBooking, fn ($query) => $query->where(fn ($row) => $row->whereNull('allocations.booking_id')
                    ->orWhere('allocations.booking_id', '!=', $exceptBooking)))
                ->where(fn ($query) => $query->whereNull('allocations.expires_at')->orWhere('allocations.expires_at', '>', now()))
                ->where(function ($query) use ($dates, $returnBranch) {
                    $query->where(fn ($overlap) => $overlap->where('allocations.ends_at', '>', $dates->start)
                        ->whereRaw("allocations.starts_at < CAST(? AS timestamptz) + vehicles.buffer_minutes * INTERVAL '1 minute'", [$dates->end]))
                        ->orWhere(fn ($oneWay) => $oneWay->whereColumn('bookings.branch_id', '!=', 'bookings.return_branch_id')
                            ->whereIn('bookings.status', self::COMMITTED)
                            ->whereRaw("bookings.starts_at < CAST(? AS timestamptz) + vehicles.buffer_minutes * INTERVAL '1 minute'", [$dates->end]));
                    if ($returnBranch !== null) {
                        $query->orWhere(fn ($future) => $future->where('vehicles.branch_id', '!=', $returnBranch)
                            ->where('allocations.ends_at', '>', $dates->start));
                    }
                });
        })->whereNotExists(VehicleTransfers::open()->selectRaw('1')
            ->whereColumn('vehicle_transfers.vehicle_id', 'vehicles.id')
            ->whereRaw("vehicle_transfers.planned_departure < CAST(? AS timestamptz) + vehicles.buffer_minutes * INTERVAL '1 minute'", [$dates->end]))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('bookings')
            ->whereColumn('bookings.vehicle_id', 'vehicles.id')->whereIn('status', self::OUT)
            ->when($exceptBooking, fn ($query) => $query->where('bookings.id', '!=', $exceptBooking))
            ->where('ends_at', '<=', now()));
    }

    public function conflicts(Vehicle $vehicle, RentalDates $dates, ?int $exceptBooking = null, ?int $returnBranch = null): bool
    {
        return !$this->available(Vehicle::whereKey($vehicle->id), $dates, $returnBranch, $exceptBooking)->exists();
    }

    public function expire(Vehicle $vehicle): void
    {
        // Caller holds the vehicle row lock.
        $holds = DB::table('allocations')->where('vehicle_id', $vehicle->id)->where('expires_at', '<=', now())->get();
        foreach ($holds as $hold) {
            if ($hold->booking_id) {
                $booking = Booking::whereKey($hold->booking_id)->where('status', 'pending_confirmation')->lockForUpdate()->first();
                if ($booking) {
                    $booking->update(['status' => 'expired']);
                    CustomerUpdates::record($booking->user_id, 'booking_status', [
                        'section' => 'booking', 'id' => $booking->id, 'reference' => $booking->reference, 'status' => 'expired',
                    ]);
                }
            }
            DB::table('allocations')->where('id', $hold->id)->delete();
        }
    }

    public function ensure(Vehicle $vehicle, RentalDates $dates, ?int $returnBranch = null): void
    {
        abort_if($this->conflicts($vehicle, $dates, returnBranch: $returnBranch), 409, 'This vehicle is unavailable for the selected dates and branches.');
    }
}
