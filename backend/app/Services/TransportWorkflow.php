<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

final class TransportWorkflow
{
    public function record(User $actor, Booking $booking, array $data): array
    {
        Access::roles($actor, ['rental_agent', 'branch_manager']);
        $collection = $data['action'] === 'collect';
        $leg = $collection ? 'collection' : 'delivery';

        return DB::transaction(function () use ($actor, $booking, $data, $collection, $leg) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($booking->vehicle_id);
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);
            $branch = $collection ? $booking->return_branch_id : $booking->branch_id;
            Access::branch($actor, $branch);
            $transport = $booking->price_snapshot['transport'][$leg] ?? null;
            abort_unless($transport, 422, __('autosphere.transport_missing'));
            $progress = $booking->transport_progress ?? [];
            $existing = $progress[$leg] ?? null;

            if ($collection) {
                abort_unless(in_array($booking->status, ['active_rental', 'overdue'], true)
                    && $vehicle->status === 'rented', 409, __('autosphere.transport_state'));
                if ($existing) {
                    abort_unless($existing['odometer'] === (int) $data['odometer']
                        && $existing['energy'] === (int) $data['energy'] && $existing['condition'] === $data['condition'],
                        409, __('autosphere.transport_state'));

                    return RentalTransport::visibleDetails($actor, $booking);
                }
                abort_if($data['odometer'] < $vehicle->mileage, 422, __('autosphere.transport_odometer'));
                $progress[$leg] = ['at' => now()->toISOString(), 'odometer' => (int) $data['odometer'],
                    'energy' => (int) $data['energy'], 'condition' => $data['condition']];
            } elseif ($data['action'] === 'recover') {
                abort_unless($booking->status === 'ready_for_pickup' && $existing
                    && $vehicle->status === RentalTransport::OUTBOUND, 409, __('autosphere.transport_state'));
                unset($progress[$leg]);
                $vehicle->update(['status' => 'available']);
            } else {
                abort_unless($booking->status === 'ready_for_pickup'
                    && $vehicle->branch_id === $branch, 409, __('autosphere.transport_state'));
                if ($existing && $vehicle->status === RentalTransport::OUTBOUND) {
                    return RentalTransport::visibleDetails($actor, $booking);
                }
                abort_unless($vehicle->status === 'available' && !$booking->ends_at->isPast()
                    && !$booking->starts_at->subMinutes($transport['minutes'])->isFuture(), 409, __('autosphere.transport_dispatch_window'));
                $allocation = DB::table('allocations')->where('booking_id', $booking->id)->where('kind', 'rental')->first();
                abort_unless($allocation, 409, __('autosphere.transport_state'));
                $vehicle->update(['status' => RentalTransport::OUTBOUND]);
                $progress[$leg] = ['at' => now()->toISOString()];
            }

            $booking->update(['transport_progress' => $progress ?: null]);
            Audit::record($actor, 'booking.transport_'.$data['action'], 'booking', $booking->id, $branch);
            if ($data['action'] !== 'recover') {
                CustomerUpdates::record($booking->user_id, $collection ? 'vehicle_collected' : 'vehicle_dispatched', [
                    'section' => 'booking', 'id' => $booking->id, 'reference' => $booking->reference,
                ]);
            }

            return RentalTransport::visibleDetails($actor, $booking);
        }, 3);
    }
}
