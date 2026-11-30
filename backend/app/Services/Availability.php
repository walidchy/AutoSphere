<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

final class Availability
{
    public const OUT = ['checked_out', 'active_rental', 'extension_requested', 'overdue'];

    public function conflicts(Vehicle $vehicle, RentalDates $dates, ?int $exceptBooking = null): bool
    {
        return DB::table('allocations')->where('vehicle_id', $vehicle->id)
            ->where('starts_at', '<', $dates->end->addMinutes($vehicle->buffer_minutes))
            ->where('ends_at', '>', $dates->start)
            ->when($exceptBooking, fn ($query) => $query->where(fn ($row) => $row->whereNull('booking_id')->orWhere('booking_id', '!=', $exceptBooking)))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists()
            || Booking::where('vehicle_id', $vehicle->id)->whereIn('status', self::OUT)
                ->when($exceptBooking, fn ($query) => $query->whereKeyNot($exceptBooking))
                ->where('ends_at', '<=', now())->exists();
    }

    public function expire(Vehicle $vehicle): void
    {
        // Caller holds the vehicle row lock.
        $holds = DB::table('allocations')->where('vehicle_id', $vehicle->id)->where('expires_at', '<=', now())->get();
        foreach ($holds as $hold) {
            if ($hold->booking_id) {
                Booking::whereKey($hold->booking_id)->where('status', 'pending_confirmation')->update(['status' => 'expired']);
            }
            DB::table('allocations')->where('id', $hold->id)->delete();
        }
    }

    public function ensure(Vehicle $vehicle, RentalDates $dates): void
    {
        abort_if($this->conflicts($vehicle, $dates), 409, 'This vehicle is unavailable for the selected dates.');
    }
}
