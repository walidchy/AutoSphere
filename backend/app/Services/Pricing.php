<?php

namespace App\Services;

use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Pricing
{
    public function quote(Vehicle $vehicle, RentalDates $dates, array $optionIds): array
    {
        $hours = max(1, (int) ceil(($dates->end->timestamp - $dates->start->timestamp) / 3600));
        $days = (int) ceil($hours / 24);
        $rates = [1 => (int) $vehicle->daily_rate, 7 => $vehicle->weekly_rate, 30 => $vehicle->monthly_rate];
        $best = [0];
        for ($day = 1; $day <= $days; $day++) {
            $best[$day] = $best[$day - 1] + $rates[1];
            foreach ([7, 30] as $period) {
                if ($rates[$period] && $day >= $period) {
                    $best[$day] = min($best[$day], $best[$day - $period] + (int) $rates[$period]);
                }
            }
        }
        $base = $best[$days];
        if ($vehicle->hourly_rate) {
            for ($day = 0; $day <= intdiv($hours, 24); $day++) {
                $base = min($base, $best[$day] + ($hours - 24 * $day) * $vehicle->hourly_rate);
            }
        }
        $options = DB::table('rental_options')->where('active', true)->whereIn('id', $optionIds)
            ->where(fn ($query) => $query->whereNull('category_id')->orWhere('category_id', $vehicle->category_id))
            ->orderBy('id')->get()->map(fn ($option) => [
                'id' => $option->id, 'name' => $option->name, 'amount' => (int) $option->price * ($option->per_day ? $days : 1),
            ])->all();
        if (count($options) !== count($optionIds)) {
            throw ValidationException::withMessages(['options' => 'An option is no longer available for this vehicle.']);
        }
        return [
            'currency' => config('autosphere.currency'), 'days' => $days, 'base' => $base,
            ...($vehicle->hourly_rate ? ['hours' => $hours] : []),
            'options' => $options, 'total' => $base + array_sum(array_column($options, 'amount')),
            'deposit' => (int) $vehicle->deposit,
            'included_km' => config('autosphere.included_km_per_day') * $days,
            'extra_km_price' => config('autosphere.extra_km_price'), 'late_hour_price' => config('autosphere.late_hour_price'),
        ];
    }
}
