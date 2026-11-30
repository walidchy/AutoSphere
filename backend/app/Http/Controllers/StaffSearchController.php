<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StaffSearchController extends Controller
{
    public function __invoke(Request $request): array
    {
        $actor = $request->user();
        Access::staff($actor);
        $term = $request->validate(['q' => 'required|string|min:2|max:80'])['q'];
        $pattern = '%'.addcslashes($term, '%_\\').'%';
        $groups = [];
        $collect = function (string $group, Builder $query, array $fields, callable $destination) use ($pattern, &$groups) {
            $query->where(function (Builder $search) use ($fields, $pattern) {
                foreach ($fields as $field) {
                    $search->orWhere($field, 'ilike', $pattern);
                }
            });
            $results = $query->orderByDesc('id')->limit(6)->get()
                ->map(fn ($row) => ['id' => $row->id, 'label' => $row->label, 'path' => $destination($row)])->all();
            if ($results) {
                $groups[] = ['kind' => $group, 'items' => $results];
            }
        };

        if ($this->allowed($actor, ['fleet_manager', 'branch_manager'])) {
            $collect('vehicles', Access::scope(DB::table('vehicles'), $actor)
                ->select('id')->selectRaw("concat_ws(' · ', reference, concat_ws(' ', brand, model)) as label"),
                ['reference', DB::raw("concat_ws(' ', brand, model)")], fn ($row) => '/staff/fleet?vehicle='.$row->id);
        }
        if ($this->allowed($actor, ['rental_agent', 'branch_manager', 'accountant', 'support'])) {
            $bookings = $this->bookings($actor);
            $bookingPath = fn ($row) => '/staff/bookings/'.$row->booking_id;
            $collect('reservations', (clone $bookings)->select('bookings.id', 'bookings.id as booking_id', 'reference as label'),
                ['reference'], $bookingPath);
            $collect('invoices', (clone $bookings)->join('invoices', 'invoices.booking_id', '=', 'bookings.id')
                ->select('invoices.id', 'bookings.id as booking_id', 'invoices.reference as label'),
                ['invoices.reference', 'bookings.reference'], $bookingPath);
            $collect('payments', (clone $bookings)->join('payments', 'payments.booking_id', '=', 'bookings.id')
                ->select('payments.id', 'bookings.id as booking_id')
                ->selectRaw("coalesce(payments.provider_reference, 'Payment #' || payments.id) as label"),
                ['payments.provider_reference', 'bookings.reference', DB::raw('payments.id::text')], $bookingPath);
            if ($this->allowed($actor, ['rental_agent', 'branch_manager'])) {
                $collect('contracts', (clone $bookings)->join('documents', 'documents.booking_id', '=', 'bookings.id')
                    ->where('documents.kind', 'contract')->select('documents.id', 'bookings.id as booking_id', 'documents.title as label'),
                    ['documents.title', 'bookings.reference'], $bookingPath);
            }
        }
        if ($this->allowed($actor, ['branch_manager', 'rental_agent', 'support'])) {
            $customers = DB::table('users')->where('users.role', 'customer')->select('id', 'name as label');
            if ($actor->role !== 'owner') {
                $customers->whereExists($this->bookings($actor)->selectRaw('1')->whereColumn('bookings.user_id', 'users.id'));
            }
            $collect('customers', $customers, ['name', 'email'], fn ($row) => '/staff/customers?customer='.$row->id);
        }
        if ($this->allowed($actor, ['branch_manager', 'sales_agent', 'accountant'])) {
            $collect('sales', Access::scope(DB::table('sales')->join('vehicles', 'vehicles.id', '=', 'sales.vehicle_id'), $actor, 'sales.branch_id')
                ->select('sales.id')->selectRaw("concat_ws(' · ', sales.reference, concat_ws(' ', vehicles.brand, vehicles.model)) as label"),
                ['sales.reference', DB::raw("concat_ws(' ', vehicles.brand, vehicles.model)")], fn ($row) => '/staff/sales?inquiry='.$row->id);
        }
        if ($this->allowed($actor, ['branch_manager', 'fleet_manager', 'rental_agent', 'sales_agent'])) {
            $collect('maintenance', Access::scope(DB::table('allocations')->join('vehicles', 'vehicles.id', '=', 'allocations.vehicle_id'),
                $actor, 'vehicles.branch_id')->where('allocations.kind', 'maintenance')
                ->select('allocations.id')->selectRaw("concat_ws(' · ', vehicles.reference, allocations.label) as label"),
                ['allocations.label', 'vehicles.reference'], fn ($row) => '/staff/calendar?allocation='.$row->id);
        }
        if ($this->allowed($actor, ['branch_manager', 'support'])) {
            $collect('support', Access::scope(DB::table('support_tickets'), $actor)->select('id', 'subject as label'),
                ['subject', DB::raw('id::text')], fn ($row) => '/staff/support/'.$row->id);
        }
        if ($actor->role === 'owner') {
            $collect('employees', DB::table('users')->whereIn('role', Access::ROLES)->select('id', 'name as label', 'role'),
                ['name', 'email'], fn ($row) => '/staff/settings?section=employees'.($row->role === 'owner' ? '' : '&entry='.$row->id));
        }

        return $groups;
    }

    private function allowed(User $user, array $roles): bool
    {
        return $user->role === 'owner' || in_array($user->role, $roles, true);
    }

    private function bookings(User $user): Builder
    {
        return DB::table('bookings')->when($user->role !== 'owner', fn (Builder $query) =>
            $query->where(fn (Builder $scope) => $scope->where('bookings.branch_id', $user->branch_id ?? -1)
                ->orWhere('bookings.return_branch_id', $user->branch_id ?? -1)));
    }
}
