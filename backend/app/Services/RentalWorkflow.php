<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RentalWorkflow
{
    private const TRANSITIONS = [
        'pending_confirmation' => ['confirmed', 'rejected', 'cancelled'],
        'confirmed' => ['ready_for_pickup', 'cancelled', 'no_show'],
        'ready_for_pickup' => ['active_rental', 'cancelled', 'no_show'],
        'active_rental' => ['returned', 'overdue'],
        'overdue' => ['returned'],
        'returned' => ['under_inspection'],
        'under_inspection' => ['completed'],
    ];

    public function __construct(private Availability $availability, private Finance $finance) {}

    public function transition(User $actor, Booking $booking, string $next, array $details): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $next, $details) {
            $returnAction = in_array($next, ['returned', 'under_inspection', 'completed'], true);
            $vehicle = Vehicle::lockForUpdate()->findOrFail($booking->vehicle_id);
            $this->availability->expire($vehicle);
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);
            if ($actor->role === 'customer') {
                abort_unless($actor->id === $booking->user_id && $next === 'cancelled' && $booking->starts_at->isFuture(), 403);
            } else {
                Access::roles($actor, ['rental_agent', 'branch_manager']);
                Access::branch($actor, $returnAction ? $booking->return_branch_id : $booking->branch_id);
            }
            $from = $booking->status;
            abort_unless(in_array($next, self::TRANSITIONS[$from] ?? [], true), 409, 'This transition is unavailable for the current status.');
            abort_if(in_array($next, ['confirmed', 'ready_for_pickup'], true) && $booking->ends_at->isPast(), 409, 'The scheduled return has passed.');
            abort_if(in_array($next, ['no_show', 'overdue'], true) && ($next === 'no_show' ? $booking->starts_at : $booking->ends_at)->isFuture(), 422, 'The scheduled deadline has yet to pass.');
            abort_if($next === 'overdue' && isset($booking->transport_progress['collection']), 409, __('autosphere.transport_state'));

            if ($next === 'confirmed') {
                $updated = DB::table('allocations')->where('booking_id', $booking->id)->where('kind', 'hold')
                    ->where('expires_at', '>', now())->update(['kind' => 'rental', 'expires_at' => null, 'updated_at' => now()]);
                abort_unless($updated === 1, 409, 'The reservation hold has expired.');
            } elseif (in_array($next, ['cancelled', 'rejected', 'no_show'], true)) {
                abort_if($booking->status === 'ready_for_pickup' && isset($booking->transport_progress['delivery']),
                    409, __('autosphere.transport_recover_first'));
                abort_if($this->finance->checkoutOpen($booking), 409, 'Wait for the card checkout to settle or expire before closing this reservation.');
                DB::table('allocations')->where('booking_id', $booking->id)->delete();
            } elseif ($next === 'active_rental') {
                $this->pickup($booking, $vehicle, $details);
            } elseif ($next === 'returned') {
                $details += $this->checkIn($booking, $vehicle, $details);
            } elseif ($next === 'completed') {
                $this->invoice($booking);
                $vehicle->update(['status' => $details['vehicle_status']]);
            }
            $booking->update(['status' => $next]);
            if (in_array($next, ['cancelled', 'rejected', 'no_show', 'returned'], true)) {
                DB::table('booking_changes')->where('booking_id', $booking->id)->where('status', 'pending')
                    ->update(['status' => 'superseded', 'updated_at' => now()]);
            }
            DB::table('booking_events')->insert([
                'booking_id' => $booking->id, 'user_id' => $actor->id, 'from_status' => $from, 'to_status' => $next,
                'reason' => $details['reason'] ?? null, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
            Audit::record($actor, 'booking.'.$next, 'booking', $booking->id,
                $returnAction ? $booking->return_branch_id : $booking->branch_id, ['from' => $from]);
            CustomerUpdates::record($booking->user_id, 'booking_status', [
                'section' => 'booking', 'id' => $booking->id, 'reference' => $booking->reference, 'status' => $next,
            ]);
            return $booking->load('vehicle');
        }, 3);
    }

    private function pickup(Booking $booking, Vehicle $vehicle, array $details): void
    {
        $delivery = isset($booking->price_snapshot['transport']['delivery']);
        abort_if($delivery && !isset($booking->transport_progress['delivery']), 409, __('autosphere.transport_dispatch_first'));
        $expectedStatus = $delivery ? RentalTransport::OUTBOUND : 'available';
        abort_unless($vehicle->branch_id === $booking->branch_id && $vehicle->status === $expectedStatus && !$booking->ends_at->isPast()
            && !$booking->starts_at->greaterThan(now()->addMinutes(30)), 409, 'The vehicle is unavailable for handover at this time.');
        abort_if(DB::table('allocations')->where('vehicle_id', $vehicle->id)->where('id', '!=',
            DB::table('allocations')->where('booking_id', $booking->id)->value('id'))
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists(),
            409, 'Another vehicle commitment is in progress.');
        abort_unless($details['odometer'] >= $vehicle->mileage, 422, 'The odometer cannot be lower than the last recorded reading.');
        $balance = $this->finance->balances($booking);
        abort_if($balance['held'] < $booking->price_snapshot['deposit']
            || (config('autosphere.payment_at_pickup') && $balance['paid'] < $booking->price_snapshot['total']),
            422, 'Record the rental payment and security deposit before handover.');
        $vehicle->update(['status' => 'rented', 'mileage' => $details['odometer']]);
    }

    private function checkIn(Booking $booking, Vehicle $vehicle, array $details): array
    {
        $price = $booking->price_snapshot;
        $collected = $booking->transport_progress['collection'] ?? null;
        abort_if(isset($price['transport']['collection']) && !$collected, 409, __('autosphere.transport_collect_first'));
        $mileage = $collected['odometer'] ?? $details['odometer'];
        abort_unless($vehicle->status === 'rented' && $mileage >= $vehicle->mileage && $details['odometer'] >= $mileage,
            422, 'Check the vehicle assignment and odometer reading.');
        $used = $mileage - $vehicle->mileage;
        $handback = $collected ? CarbonImmutable::parse($collected['at']) : now();
        $late = max(0, $handback->timestamp - $booking->ends_at->timestamp);
        $vehicle->update(['status' => 'inspection', 'mileage' => $details['odometer'], 'branch_id' => $booking->return_branch_id]);

        return ['distance' => $used, 'mileage_charge' => max(0, $used - $price['included_km']) * $price['extra_km_price'],
            'late_charge' => (int) ceil($late / 3600) * $price['late_hour_price']];
    }

    private function invoice(Booking $booking): void
    {
        $return = DB::table('booking_events')->where('booking_id', $booking->id)->where('to_status', 'returned')->first();
        $details = json_decode($return->details, true, flags: JSON_THROW_ON_ERROR);
        $price = $booking->price_snapshot;
        $price['late_charge'] = $details['late_charge'];
        $price['mileage_charge'] = $details['mileage_charge'];
        $price['total'] += $details['late_charge'] + $details['mileage_charge'];
        $price['balance_at_issue'] = $price['total'] - $this->finance->balances($booking)['paid'];
        $customer = User::findOrFail($booking->user_id);
        DB::table('invoices')->insert([
            'booking_id' => $booking->id, 'reference' => 'INV-'.$booking->reference,
            'snapshot' => json_encode([
                ...$price, 'customer' => $customer->name, 'vehicle' => $booking->vehicle->brand.' '.$booking->vehicle->model,
                'business' => config('autosphere.name'), 'pickup' => $booking->starts_at, 'return' => $booking->ends_at,
            ], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
