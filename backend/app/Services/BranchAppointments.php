<?php

namespace App\Services;

use App\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class BranchAppointments
{
    public static function allowsSalesAppointment(Branch $branch, CarbonImmutable $start): bool
    {
        return $branch->openAt($start) && $branch->openAt($start->addHour()->subMinute());
    }

    public static function ensure(int $pickup, int $return, RentalDates $dates, bool $lock = false, bool $checkPickup = true, ?RentalDates $occupancy = null): void
    {
        $query = Branch::whereIn('id', [$pickup, $return])->orderBy('id');
        $branches = ($lock ? $query->sharedLock() : $query)->get()->keyBy('id');
        abort_unless(($branches[$pickup]->active ?? false) && ($branches[$return]->active ?? false),
            422, 'Select active pickup and return branches.');
        if ($checkPickup && (!$branches[$pickup]->openAt($dates->start) || ($occupancy && !$branches[$pickup]->openAt($occupancy->start)))) {
            throw ValidationException::withMessages(['starts_at' => __('autosphere.branch_pickup_closed')]);
        }
        if (!$branches[$return]->openAt($dates->end) || ($occupancy && !$branches[$return]->openAt($occupancy->end))) {
            throw ValidationException::withMessages(['ends_at' => __('autosphere.branch_return_closed')]);
        }
    }
}
