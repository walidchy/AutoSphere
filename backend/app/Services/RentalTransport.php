<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RentalTransport
{
    public const LEGS = ['delivery', 'collection'];

    public const OUTBOUND = 'delivery_outbound';

    public function resolve(array $input, bool $lock = false): array
    {
        $requested = array_intersect_key($input, array_flip(self::LEGS));
        $ids = array_column($requested, 'zone_id');
        if (!$ids) {
            return [];
        }
        $query = DB::table('delivery_zones')->whereIn('id', $ids)->where('active', true)->orderBy('id');
        $zones = ($lock ? $query->sharedLock() : $query)->get()->keyBy('id');
        $result = [];
        foreach ($requested as $leg => $destination) {
            $zone = $zones->get((int) $destination['zone_id']);
            $branch = (int) $input[$leg === 'delivery' ? 'branch_id' : 'return_branch_id'];
            $fee = $leg.'_fee';
            if (!$zone || $zone->branch_id !== $branch || $zone->$fee === null
                || !str_starts_with($destination['postcode'], $zone->postal_prefix)) {
                throw ValidationException::withMessages([$leg.'.zone_id' => __('autosphere.transport_area')]);
            }
            $result[$leg] = ['name' => $zone->name, 'fee' => $zone->$fee, 'minutes' => $zone->travel_minutes];
        }

        return $result;
    }

    public static function occupancy(RentalDates $dates, array $transport): RentalDates
    {
        return new RentalDates(
            $dates->start->subMinutes($transport['delivery']['minutes'] ?? 0),
            $dates->end->addMinutes($transport['collection']['minutes'] ?? 0),
        );
    }

    public static function addFees(array $price, array $transport): array
    {
        if ($transport) {
            $price['transport'] = $transport;
            $price['total'] += array_sum(array_column($transport, 'fee'));
        }

        return $price;
    }

    public static function visibleDetails(User $actor, Booking $booking): array
    {
        $details = [];
        foreach ($booking->transport_addresses ?? [] as $leg => $address) {
            $branch = $leg === 'delivery' ? $booking->branch_id : $booking->return_branch_id;
            $authorized = ($actor->role === 'customer' && $actor->id === $booking->user_id)
                || $actor->role === 'owner'
                || (in_array($actor->role, ['rental_agent', 'branch_manager'], true) && $actor->branch_id === $branch);
            if ($authorized) {
                $details[$leg] = [
                    'address' => $address['address'], 'postcode' => $address['postcode'],
                    'recorded_at' => $booking->transport_progress[$leg]['at'] ?? null,
                ];
            }
        }

        return $details;
    }
}
