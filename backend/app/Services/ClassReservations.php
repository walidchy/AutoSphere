<?php

namespace App\Services;

use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

final class ClassReservations
{
    public function __construct(private Availability $availability) {}

    public function selectVehicle(array $input, RentalDates $dates, bool $lock): Vehicle
    {
        $category = (int) $input['class_category_id'];
        $branch = (int) $input['branch_id'];
        if ($lock) {
            DB::selectOne('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["class-reservation:$category:$branch"]);
        }
        $categories = DB::table('categories')->where('id', $category)->where('class_reservations', true);
        abort_unless(($lock ? $categories->sharedLock() : $categories)->first(), 422, __('autosphere.class_disabled'));

        $pool = Vehicle::listed()->where('category_id', $category)->where('branch_id', $branch)
            ->where('daily_rate', '>', 0)->whereIn('status', ['available', 'rented', 'cleaning']);
        $this->availability->available($pool, $dates, (int) $input['return_branch_id']);
        $pool->orderBy('daily_rate')->orderBy('id');
        $selected = ($lock ? $pool->lock('FOR UPDATE SKIP LOCKED') : $pool)->first();
        abort_unless($selected, 409, __('autosphere.class_unavailable'));

        return $selected;
    }
}
