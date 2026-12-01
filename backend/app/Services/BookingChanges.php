<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

final class BookingChanges
{
    public function __construct(private Availability $availability, private Pricing $pricing, private Finance $finance) {}

    public function quote(Booking $booking, Vehicle $vehicle, RentalDates $dates, bool $lock = false): array
    {
        $active = in_array($booking->status, Availability::OUT, true);
        abort_if(isset($booking->transport_progress['collection']) || (!$active && isset($booking->transport_progress['delivery'])),
            409, __('autosphere.transport_change_unavailable'));
        abort_unless($active || in_array($booking->status, ['confirmed', 'ready_for_pickup'], true), 409, 'This reservation cannot be changed.');
        abort_if($dates->end->isPast(), 422, 'Choose a future return time.');
        if ($active) {
            abort_unless($dates->start->eq($booking->starts_at) && $dates->end->gt($booking->ends_at), 422,
                'An active rental can only be extended from its existing pickup time.');
        } else {
            abort_if($dates->start->isPast(), 422, 'Choose a future pickup time.');
            abort_if($dates->start->eq($booking->starts_at) && $dates->end->eq($booking->ends_at), 422, 'Choose different pickup or return times.');
        }
        abort_unless($booking->price_snapshot['currency'] === config('autosphere.currency'), 409, 'This booking uses a different currency.');
        $transport = $booking->price_snapshot['transport'] ?? [];
        $occupied = RentalTransport::occupancy($dates, $transport);
        abort_if(!$active && $occupied->start->isPast(), 422, __('autosphere.transport_advance'));
        BranchAppointments::ensure($booking->branch_id, $booking->return_branch_id, $dates, lock: $lock, checkPickup: !$active, occupancy: $occupied);
        abort_if($this->availability->conflicts($vehicle, $occupied, $booking->id, $booking->return_branch_id), 409, 'The proposed times conflict with another commitment.');

        $price = $this->pricing->quote($vehicle, $dates, array_column($booking->price_snapshot['options'], 'id'));
        $original = $booking->price_snapshot;
        $price['deposit'] = $original['deposit'];
        if (isset($original['promotion'])) {
            $price['discount'] = min($original['discount'], $price['base']);
            $price['promotion'] = $original['promotion'];
            $price['total'] -= $price['discount'];
        }
        $price = RentalTransport::addFees($price, $transport);
        abort_if($this->finance->balances($booking)['paid'] > $price['total'], 409, 'Review the recorded payments before lowering the rental total.');
        return $price;
    }

    public function request(User $actor, Booking $booking, array $data): object
    {
        return DB::transaction(function () use ($actor, $booking, $data) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($booking->vehicle_id);
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);
            $dates = RentalDates::from($data, future: false);
            $this->availability->expire($vehicle);
            $current = DB::table('booking_changes')->where('booking_id', $booking->id)->where('status', 'pending')->first();
            if ($current) {
                abort_unless($dates->start->equalTo($current->starts_at) && $dates->end->equalTo($current->ends_at)
                    && $current->reason === $data['reason']
                    && (int) $data['expected_total'] === json_decode($current->proposal, true, flags: JSON_THROW_ON_ERROR)['total'],
                    409, 'A different change request is already awaiting review.');
                return $current;
            }
            $price = $this->quote($booking, $vehicle, $dates, lock: true);
            abort_unless((int) $data['expected_total'] === $price['total'], 409, 'Review a new quote before submitting.');
            $id = DB::table('booking_changes')->insertGetId([
                'booking_id' => $booking->id, 'requested_by' => $actor->id, 'starts_at' => $dates->start, 'ends_at' => $dates->end,
                'previous' => json_encode(['starts_at' => $booking->starts_at, 'ends_at' => $booking->ends_at, 'price' => $booking->price_snapshot], JSON_THROW_ON_ERROR),
                'proposal' => json_encode($price, JSON_THROW_ON_ERROR), 'reason' => $data['reason'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($actor, 'booking.change_requested', 'booking', $booking->id, $booking->branch_id);
            return DB::table('booking_changes')->find($id);
        }, 3);
    }

    public function review(User $actor, Booking $booking, int $id, array $data): object
    {
        return DB::transaction(function () use ($actor, $booking, $id, $data) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($booking->vehicle_id);
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);
            $change = DB::table('booking_changes')->where('booking_id', $booking->id)->find($id);
            abort_unless($change, 404);
            if ($change->status === $data['status']) {
                return $change;
            }
            abort_unless($change->status === 'pending', 409, 'This request was already reviewed.');
            if ($data['status'] === 'approved') {
                abort_if($this->finance->checkoutOpen($booking), 409, 'Wait for the card checkout to settle or expire before changing this reservation.');
                $this->availability->expire($vehicle);
                $dates = new RentalDates(\Carbon\CarbonImmutable::parse($change->starts_at), \Carbon\CarbonImmutable::parse($change->ends_at));
                $proposal = json_decode($change->proposal, true, flags: JSON_THROW_ON_ERROR);
                $price = $this->quote($booking, $vehicle, $dates, lock: true);
                abort_unless($price === $proposal, 409, 'The proposed price or conditions changed. Request a new quote.');
                $occupied = RentalTransport::occupancy($dates, $price['transport'] ?? []);
                $matched = DB::table('allocations')->where('booking_id', $booking->id)->where('kind', 'rental')->update([
                    'starts_at' => $occupied->start->utc(), 'ends_at' => $occupied->end->utc()->addMinutes($vehicle->buffer_minutes), 'updated_at' => now(),
                ]);
                abort_unless($matched === 1, 409, 'The current vehicle allocation could not be found.');
                $booking->update(['starts_at' => $dates->start->utc(), 'ends_at' => $dates->end->utc(), 'price_snapshot' => $price]);
            }
            DB::table('booking_changes')->where('id', $id)->update(['status' => $data['status'], 'reviewed_by' => $actor->id,
                'review_notes' => $data['review_notes'] ?? null, 'updated_at' => now()]);
            Audit::record($actor, 'booking.change_'.$data['status'], 'booking', $booking->id, $booking->branch_id, ['change_id' => $id]);
            CustomerUpdates::record($booking->user_id, 'booking_change', [
                'section' => 'booking', 'id' => $booking->id, 'reference' => $booking->reference, 'status' => $data['status'],
            ]);
            return DB::table('booking_changes')->find($id);
        }, 3);
    }
}
