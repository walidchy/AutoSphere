<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Bookings
{
    public function __construct(private Availability $availability, private Pricing $pricing, private Promotions $promotions) {}

    public function estimate(array $input, ?User $customer = null): array
    {
        $vehicle = Vehicle::listed()->findOrFail($input['vehicle_id']);
        $dates = RentalDates::from($input);
        $this->validateVehicle($vehicle, $input);
        $this->availability->ensure($vehicle, $dates, (int) $input['return_branch_id']);
        $price = $this->pricing->quote($vehicle, $dates, $input['options'] ?? []);
        return $this->promotions->apply($price, $vehicle, $input['coupon'] ?? null, $customer);
    }

    public function create(User $actor, User $customer, array $input): Booking
    {
        return DB::transaction(function () use ($actor, $customer, $input) {
            User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $optionIds = array_map('intval', $input['options'] ?? []);
            sort($optionIds);
            $attempt = [
                (int) $input['vehicle_id'], (int) $input['branch_id'], (int) $input['return_branch_id'],
                $input['starts_at'], $input['ends_at'], $optionIds, $input['phone'], $input['payment_method'],
            ];
            if (!empty($input['coupon'])) {
                $attempt[] = strtoupper($input['coupon']);
            }
            $hash = hash('sha256', json_encode($attempt, JSON_THROW_ON_ERROR));
            $existing = Booking::where('user_id', $customer->id)->where('request_key', $input['request_key'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->request_hash, $hash), 409, 'This request reference was already used for different booking details.');
                if ($actor->id !== $customer->id) {
                    Access::branch($actor, $existing->branch_id);
                }
                return $existing;
            }

            $vehicle = Vehicle::listed()->lockForUpdate()->findOrFail($input['vehicle_id']);
            if ($actor->id !== $customer->id) {
                Access::branch($actor, $vehicle->branch_id);
            }
            $dates = RentalDates::from($input);
            $this->validateVehicle($vehicle, $input, lock: true);
            $this->availability->expire($vehicle);
            $this->availability->ensure($vehicle, $dates, (int) $input['return_branch_id']);
            $price = $this->pricing->quote($vehicle, $dates, $optionIds);
            $price = $this->promotions->apply($price, $vehicle, $input['coupon'] ?? null, $customer, lock: true);
            if (isset($input['expected_total'])) {
                abort_unless($price['total'] === (int) $input['expected_total'] && $price['deposit'] === (int) $input['expected_deposit'],
                    409, 'The price changed. Review a new estimate before submitting.');
            }
            $booking = Booking::create([
                'reference' => 'AS-'.Str::upper(Str::random(12)), 'user_id' => $customer->id,
                'vehicle_id' => $vehicle->id, 'branch_id' => $vehicle->branch_id, 'return_branch_id' => $input['return_branch_id'],
                'request_key' => $input['request_key'], 'request_hash' => $hash,
                'starts_at' => $dates->start, 'ends_at' => $dates->end,
                'phone' => $input['phone'], 'payment_method' => $input['payment_method'],
                'price_snapshot' => $price, 'terms_snapshot' => ['rental' => config('autosphere.rent_terms'), 'accepted_at' => now()->toISOString()],
                'status' => 'pending_confirmation',
            ]);
            DB::table('allocations')->insert([
                'vehicle_id' => $vehicle->id, 'booking_id' => $booking->id, 'kind' => 'hold',
                'starts_at' => $dates->start, 'ends_at' => $dates->end->addMinutes($vehicle->buffer_minutes),
                'expires_at' => now()->addMinutes(config('autosphere.hold_minutes')), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->promotions->redeem($booking);
            Audit::record($actor, 'booking.created', 'booking', $booking->id, $booking->branch_id);
            CustomerUpdates::record($customer->id, 'booking_requested', ['section' => 'booking', 'id' => $booking->id, 'reference' => $booking->reference]);
            return $booking;
        }, 3);
    }

    private function validateVehicle(Vehicle $vehicle, array $input, bool $lock = false): void
    {
        abort_unless($vehicle->daily_rate > 0 && in_array($vehicle->status, ['available', 'rented', 'cleaning'], true), 409, 'This vehicle is currently unavailable for rent.');
        abort_unless($vehicle->branch_id === (int) $input['branch_id'], 422, 'Select the vehicle’s pickup branch.');
        $branches = DB::table('branches')->whereIn('id', [$vehicle->branch_id, (int) $input['return_branch_id']])->orderBy('id');
        $branches = ($lock ? $branches->sharedLock() : $branches)->get(['id', 'active'])->keyBy('id');
        abort_unless(($branches[$vehicle->branch_id]->active ?? false) && ($branches[(int) $input['return_branch_id']]->active ?? false),
            422, 'Select active pickup and return branches.');
    }
}
