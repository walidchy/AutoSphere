<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

final class Promotions
{
    public function apply(array $price, Vehicle $vehicle, ?string $code, ?User $customer, bool $lock = false): array
    {
        if (!$code) {
            return $price;
        }
        $query = DB::table('promotions')->where('code', strtoupper($code))->where('active', true)
            ->where('starts_at', '<=', now())->where('ends_at', '>', now());
        $promotion = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($promotion && $price['days'] >= $promotion->minimum_days && $price['base'] >= $promotion->minimum_base
            && (!$promotion->branch_id || $promotion->branch_id === $vehicle->branch_id)
            && (!$promotion->category_id || $promotion->category_id === $vehicle->category_id)
            && (!$promotion->vehicle_id || $promotion->vehicle_id === $vehicle->id),
            422, 'This promotion is unavailable for the selected vehicle or dates.');

        $redemptions = DB::table('promotion_redemptions')->join('bookings', 'bookings.id', '=', 'promotion_redemptions.booking_id')
            ->where('promotion_id', $promotion->id)->whereNotIn('bookings.status', ['expired', 'cancelled', 'rejected'])
            ->where(fn ($q) => $q->where('bookings.status', '!=', 'pending_confirmation')->orWhereExists(fn ($q) => $q->selectRaw('1')
                ->from('allocations')->whereColumn('allocations.booking_id', 'bookings.id')->where('expires_at', '>', now())));
        if ($promotion->max_uses !== null) {
            abort_if((clone $redemptions)->count() >= $promotion->max_uses, 409, 'This promotion has reached its redemption limit.');
        }
        if ($promotion->max_per_customer !== null) {
            abort_unless($customer, 422, 'Sign in to apply this promotion.');
            abort_if($redemptions->where('promotion_redemptions.user_id', $customer->id)->count() >= $promotion->max_per_customer,
                409, 'This promotion has reached its limit for your account.');
        }
        $discount = $promotion->type === 'percent'
            ? intdiv($price['base'] * $promotion->value + 50, 100)
            : min($price['base'], $promotion->value);
        $price['discount'] = $discount;
        $price['promotion'] = ['id' => $promotion->id, 'name' => $promotion->name, 'code' => $promotion->code];
        $price['total'] -= $discount;
        return $price;
    }

    public function redeem(Booking $booking): void
    {
        if (isset($booking->price_snapshot['promotion'])) {
            DB::table('promotion_redemptions')->insert([
                'booking_id' => $booking->id, 'promotion_id' => $booking->price_snapshot['promotion']['id'],
                'user_id' => $booking->user_id, 'created_at' => now(),
            ]);
        }
    }
}
