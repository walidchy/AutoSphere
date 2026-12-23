<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Branch;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Access;
use App\Services\Audit;
use App\Services\Availability;
use App\Services\BranchAppointments;
use App\Services\MaintenanceOrders;
use App\Services\OperationsReport;
use App\Services\VehicleTransfers;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\Password;

class AdminController extends Controller
{
    public function dashboard(Request $request, OperationsReport $report)
    {
        $actor = $request->user();
        Access::staff($actor);
        $filters = $request->validate([
            'branch' => 'sometimes|integer|exists:branches,id',
            'category' => 'sometimes|integer|exists:categories,id',
            'from' => 'required_with:to|date_format:Y-m-d',
            'to' => 'required_with:from|date_format:Y-m-d|after_or_equal:from',
        ]);
        $branch = $filters['branch'] ?? null;
        $category = $filters['category'] ?? null;
        if ($branch) {
            Access::branch($actor, (int) $branch);
        }
        $vehicles = Access::scope(Vehicle::query(), $actor)->when($branch, fn ($q) => $q->where('branch_id', $branch))
            ->when($category, fn ($q) => $q->where('category_id', $category));
        $rentalQuery = Booking::query()->when($category, fn ($q) => $q->whereRelation('vehicle', 'category_id', $category));
        $bookings = Access::scope(clone $rentalQuery, $actor)->when($branch, fn ($q) => $q->where('branch_id', $branch));
        $returns = Access::scope(clone $rentalQuery, $actor, 'return_branch_id')->when($branch, fn ($q) => $q->where('return_branch_id', $branch));
        $today = CarbonImmutable::now();
        $dateRange = isset($filters['from'], $filters['to']);
        $timezone = config('autosphere.timezone');
        $from = $dateRange ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['from'], $timezone)->utc() : $today;
        $to = $dateRange ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['to'], $timezone)->addDay()->utc() : $today->addDays(7);
        $pickupStates = ['confirmed', 'ready_for_pickup'];
        $returnStates = ['confirmed', 'ready_for_pickup', 'active_rental'];
        if ($dateRange) {
            $handled = ['overdue', 'returned', 'under_inspection', 'completed'];
            $pickupStates = [...$pickupStates, 'active_rental', ...$handled];
            $returnStates = [...$returnStates, ...$handled];
        }
        $available = (clone $vehicles)->where('status', 'available')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('allocations')
            ->whereColumn('allocations.vehicle_id', 'vehicles.id')->where('starts_at', '<=', $today)->where('ends_at', '>', $today)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $today)));
        $pickups = (clone $bookings)->whereIn('status', $pickupStates);
        $dropoffs = (clone $returns)->whereIn('status', $returnStates);
        $metrics = [
            'fleet' => (clone $vehicles)->whereNotIn('status', ['sold', 'archived'])->count(),
            'available' => (clone $available)->count(),
            'rented' => (clone $vehicles)->where('status', 'rented')->count(),
            'maintenance' => (clone $vehicles)->where('status', 'maintenance')->count(),
            'pending' => (clone $bookings)->where('status', 'pending_confirmation')->whereExists(fn ($q) => $q->selectRaw('1')->from('allocations')
                ->whereColumn('allocations.booking_id', 'bookings.id')->where('expires_at', '>', $today))->count(),
            'pickups' => (clone $pickups)->where('starts_at', '>=', $from)->where('starts_at', '<', $to)->count(),
            'returns' => (clone $dropoffs)->where('ends_at', '>=', $from)->where('ends_at', '<', $to)->count(),
            'overdue' => (clone $bookings)->whereIn('status', ['active_rental', 'overdue'])->where('ends_at', '<', $today)->count(),
            'for_sale' => (clone $vehicles)->listed()->where('sale_price', '>', 0)->where('status', '!=', 'sale_reserved')->count(),
            'sold' => (clone $vehicles)->where('status', 'sold')->count(),
        ];
        $activity = Access::scope(DB::table('audit_events'), $actor)->when($branch, fn ($q) => $q->where('branch_id', $branch))
            ->when($dateRange, fn ($q) => $q->where('created_at', '>=', $from)->where('created_at', '<', $to))
            ->when(!in_array($actor->role, ['owner', 'accountant'], true), fn ($q) => $q->where('subject', '!=', 'payment'))
            ->latest()->orderByDesc('id')->limit(10)->get(['action', 'subject', 'subject_id', 'created_at']);
        return ['metrics' => $metrics, 'activity' => $activity,
            'schedule' => $report->schedule($pickups, $dropoffs, $from, $to),
            'branches' => $report->fleetBy('branch_id', $vehicles, $available),
            'categories' => $report->fleetBy('category_id', $vehicles, $available),
            'handovers' => $report->handovers($actor, (clone $bookings)->whereIn('status', ['confirmed', 'ready_for_pickup']),
                (clone $returns)->whereIn('status', ['active_rental', 'overdue']))];
    }

    public function finance(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['accountant']);
        $data = $request->validate(['from' => 'sometimes|date_format:Y-m-d', 'to' => 'sometimes|date_format:Y-m-d|after_or_equal:from',
            'branch' => 'sometimes|integer|exists:branches,id']);
        $branch = $data['branch'] ?? null;
        if ($branch) {
            Access::branch($actor, (int) $branch);
        }
        $base = Access::scope(DB::table('payments')->join('bookings', 'bookings.id', '=', 'payments.booking_id'), $actor, 'bookings.branch_id')
            ->whereRaw("bookings.price_snapshot->>'currency' = ?", [config('autosphere.currency')])
            ->when($branch, fn ($q) => $q->where('bookings.branch_id', $branch));
        $all = (clone $base)->selectRaw('type, sum(amount) as value')->groupBy('type')->pluck('value', 'type');
        $payments = $base->when($data['from'] ?? null, fn ($q, $from) => $q->whereDate('payments.created_at', '>=', $from))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->whereDate('payments.created_at', '<=', $to));
        $monthly = (clone $payments)->whereIn('type', ['rental_payment', 'rental_refund'])
            ->selectRaw("to_char(payments.created_at, 'YYYY-MM') as month, sum(case when type = 'rental_payment' then amount else -amount end) as revenue")
            ->groupBy('month')->orderBy('month')->get();
        $types = (clone $payments)->selectRaw('type, sum(amount) as value')->groupBy('type')->pluck('value', 'type');
        $expenses = Access::scope(DB::table('expenses'), $actor)->where('status', 'approved')
            ->where('currency', config('autosphere.currency'))->when($branch, fn ($q) => $q->where('branch_id', $branch))
            ->when($data['from'] ?? null, fn ($q, $from) => $q->where('spent_on', '>=', $from))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->where('spent_on', '<=', $to));
        $rentalNet = (int) ($types['rental_payment'] ?? 0) - (int) ($types['rental_refund'] ?? 0);
        $approvedExpenses = (int) $expenses->sum('amount');
        $saleLedger = Access::scope(DB::table('sale_payments')->join('sales', 'sales.id', '=', 'sale_payments.sale_id'), $actor, 'sales.branch_id')
            ->where('sale_payments.currency', config('autosphere.currency'))->when($branch, fn ($q) => $q->where('sales.branch_id', $branch));
        $saleDeposits = (int) (clone $saleLedger)->where('sales.status', 'reserved')
            ->selectRaw("coalesce(sum(case when sale_payments.type = 'refund' then -amount else amount end), 0) as total")->first()->total;
        $sales = (clone $saleLedger)->whereIn('sales.status', ['sold', 'delivered'])
            ->when($data['from'] ?? null, fn ($q, $from) => $q->whereDate('sale_payments.created_at', '>=', $from))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->whereDate('sale_payments.created_at', '<=', $to));
        $salesNet = (int) (clone $sales)->selectRaw("coalesce(sum(case when sale_payments.type = 'refund' then -amount else amount end), 0) as total")->first()->total;
        $salesMonthly = $sales->selectRaw("to_char(sale_payments.created_at, 'YYYY-MM') as month, sum(case when sale_payments.type = 'refund' then -amount else amount end) as receipts")
            ->groupBy('month')->orderBy('month')->get();
        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($payments) {
                $csv = fopen('php://output', 'wb');
                fputcsv($csv, ['Reference', 'Type', 'Method', 'Minor units', 'Currency', 'Recorded at'], escape: '');
                $entries = $payments->orderBy('payments.id')->select('bookings.reference', 'payments.type', 'payments.method', 'payments.amount', 'payments.created_at')->cursor();
                foreach ($entries as $entry) {
                    fputcsv($csv, [$entry->reference, $entry->type, $entry->method, $entry->amount, config('autosphere.currency'), $entry->created_at], escape: '');
                }
                fclose($csv);
            }, 'autosphere-rental-transactions.csv', ['Content-Type' => 'text/csv']);
        }
        return ['monthly' => $monthly, 'sales_monthly' => $salesMonthly, 'rental_net' => $rentalNet, 'sales_net' => $salesNet,
            'reserved_sale_receipts' => $saleDeposits, 'approved_expenses' => $approvedExpenses,
            'operating_margin' => $rentalNet + $salesNet - $approvedExpenses,
            'rental_refunds' => (int) ($types['rental_refund'] ?? 0),
            'held_deposits' => (int) ($all['deposit_collection'] ?? 0) - (int) ($all['deposit_release'] ?? 0),
            'transactions' => $payments->latest('payments.created_at')->orderByDesc('payments.id')->select('payments.id',
                'payments.type', 'payments.method', 'payments.amount', 'payments.created_at', 'bookings.reference')->paginate(25)];
    }

    public function customers(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['branch_manager', 'rental_agent', 'support']);
        $filters = $request->validate(['q' => 'sometimes|string|max:100', 'customer' => 'sometimes|integer|min:1']);
        $q = $filters['q'] ?? '';
        $query = User::where('role', 'customer')->where(fn ($user) => $user
            ->whereRaw('lower(name) like ?', ['%'.addcslashes(strtolower($q), '\\%_').'%'])
            ->orWhere('email', strtolower($q)));
        if (isset($filters['customer'])) {
            $query->whereKey($filters['customer']);
        }
        if ($actor->role !== 'owner') {
            $query->where(fn ($users) => $users->whereIn('id', fn ($s) => $s->select('user_id')->from('bookings')
                ->where(fn ($location) => $location->where('branch_id', $actor->branch_id ?? -1)->orWhere('return_branch_id', $actor->branch_id ?? -1)))
                ->orWhere('email', strtolower($q)));
        }
        return $query->orderBy('name')->paginate(20, ['id', 'name', 'email', 'created_at']);
    }

    public function configuration(Request $request)
    {
        Access::roles($request->user(), []);
        return [
            'branches' => Branch::orderBy('id')->get(),
            'categories' => DB::table('categories')->orderBy('name')->get(),
            'options' => DB::table('rental_options')->orderBy('name')->get(),
            'employees' => User::whereIn('role', Access::ROLES)->orderBy('name')->get(['id', 'name', 'email', 'role', 'branch_id', 'active']),
            'roles' => Access::ROLES,
        ];
    }

    public function branch(Request $request, ?int $id = null)
    {
        Access::roles($request->user(), []);
        $weekdays = implode(',', Branch::DAYS);
        $data = $request->validate([
            'name' => 'required|string|max:100', 'city' => 'required|string|max:100', 'address' => 'required|string|max:200',
            'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180',
            'active' => 'required|boolean',
            'phone' => 'nullable|string|max:40|regex:/^[+0-9(). \-]+$/D', 'email' => 'nullable|email:rfc|max:254',
            'pickup_instructions' => 'nullable|string|max:1200', 'return_instructions' => 'nullable|string|max:1200',
            'opening_hours' => 'nullable|array:'.$weekdays.'|required_array_keys:'.$weekdays,
            'opening_hours.*' => 'nullable|array:opens,closes|required_array_keys:opens,closes',
            'opening_hours.*.opens' => 'date_format:H:i',
            'opening_hours.*.closes' => 'date_format:H:i',
            'closed_dates' => 'nullable|array|list|max:366',
            'closed_dates.*' => 'required|distinct|date_format:Y-m-d',
        ]);
        foreach ($data['opening_hours'] ?? [] as $day => $hours) {
            if ($hours && $hours['closes'] <= $hours['opens']) {
                throw ValidationException::withMessages(['opening_hours.'.$day.'.closes' => __('autosphere.branch_hours_order')]);
            }
        }
        return DB::transaction(function () use ($request, $data, $id) {
            $branch = $id ? Branch::lockForUpdate()->findOrFail($id) : new Branch();
            $branch->fill($data);
            if ($branch->exists && (!$branch->active || $branch->isDirty(['opening_hours', 'closed_dates']))) {
                $appointments = DB::table('sales')->where('branch_id', $id)->where('status', 'appointment_scheduled')
                    ->where('appointment_at', '>', now()->subHour())->select('appointment_at');
                foreach ($appointments->cursor() as $appointment) {
                    abort_unless(BranchAppointments::allowsSalesAppointment($branch, CarbonImmutable::parse($appointment->appointment_at)),
                        409, __('autosphere.branch_sales_appointment_commitment'));
                }
                $commitments = Booking::where(fn ($q) => $q->where('branch_id', $id)->orWhere('return_branch_id', $id))
                    ->whereIn('status', [...Availability::COMMITTED, 'returned', 'under_inspection'])
                    ->where(fn ($q) => $q->where('status', '!=', 'pending_confirmation')->orWhereExists(fn ($allocation) => $allocation
                        ->selectRaw('1')->from('allocations')->whereColumn('allocations.booking_id', 'bookings.id')->where('expires_at', '>', now())));
                if (!$branch->active) {
                    abort_if(MaintenanceOrders::open()->where('branch_id', $id)->exists(), 409, __('autosphere.maintenance_open'));
                    abort_if($commitments->exists(), 409, 'Complete or cancel this branch’s open reservations before deactivating it.');
                    abort_if(VehicleTransfers::open()->where(fn ($q) => $q->where('origin_id', $id)->orWhere('destination_id', $id))->exists(),
                        409, 'Complete or cancel this branch’s open transfers before deactivating it.');
                } else {
                    foreach ($commitments->where('ends_at', '>=', now())->cursor() as $booking) {
                        $dates = new \App\Services\RentalDates($booking->starts_at, $booking->ends_at);
                        $occupied = \App\Services\RentalTransport::occupancy($dates, $booking->price_snapshot['transport'] ?? []);
                        $closesPickup = $booking->branch_id === $id && $dates->start->isFuture()
                            && (!$branch->openAt($dates->start) || !$branch->openAt($occupied->start));
                        $closesReturn = $booking->return_branch_id === $id
                            && (!$branch->openAt($dates->end) || !$branch->openAt($occupied->end));
                        abort_if($closesPickup || $closesReturn, 409, __('autosphere.branch_hours_commitment'));
                    }
                }
            }
            $branch->save();
            Audit::record($request->user(), 'branches.saved', 'branches', $branch->id, $branch->id);

            return $branch->refresh();
        });
    }

    public function category(Request $request, ?int $id = null)
    {
        Access::roles($request->user(), []);
        $data = $request->validate(['name' => 'required|string|max:80', 'class_reservations' => 'sometimes|boolean']);
        $data['slug'] = Str::slug($data['name']);
        abort_if($data['slug'] === '', 422, 'Enter a category name that can be used in a URL.');
        abort_if(DB::table('categories')->where('slug', $data['slug'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists(), 422, 'The category already exists.');
        return $this->upsert($request, 'categories', $data, $id);
    }

    public function option(Request $request, ?int $id = null)
    {
        Access::roles($request->user(), []);
        return $this->upsert($request, 'rental_options', $request->validate([
            'name' => 'required|string|max:100', 'category_id' => 'nullable|integer|exists:categories,id',
            'price' => 'required|integer|min:0|max:100000000', 'per_day' => 'required|boolean', 'active' => 'required|boolean',
        ]), $id);
    }

    public function employee(Request $request)
    {
        Access::roles($request->user(), []);
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
        $data = $request->validate([
            'name' => 'required|string|max:100', 'email' => 'required|email|max:254|unique:users',
            'password' => ['required', 'string', 'max:128', Password::min(12)],
            'role' => ['required', \Illuminate\Validation\Rule::in(array_diff(Access::ROLES, ['owner']))],
            'branch_id' => 'required_unless:role,content_manager|nullable|integer|exists:branches,id',
        ]);
        return DB::transaction(function () use ($request, $data) {
            $user = new User();
            $user->forceFill($data)->save();
            Audit::record($request->user(), 'employee.created', 'employee', $user->id, $user->branch_id);
            return response()->json($user, 201);
        });
    }

    public function updateEmployee(Request $request, int $id)
    {
        $actor = $request->user();
        Access::roles($actor, []);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'role' => ['required', \Illuminate\Validation\Rule::in(array_diff(Access::ROLES, ['owner']))],
            'branch_id' => 'required_unless:role,content_manager|nullable|integer|exists:branches,id',
            'active' => 'required|boolean',
            'password' => ['nullable', 'string', 'max:128', Password::min(12)],
        ]);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        return DB::transaction(function () use ($actor, $id, $data) {
            $user = User::whereIn('role', array_diff(Access::ROLES, ['owner']))->lockForUpdate()->findOrFail($id);
            $old = $user->only(['role', 'branch_id', 'active']);
            $user->forceFill($data);
            $revoke = $user->isDirty(['role', 'branch_id', 'active', 'password']);
            if ($revoke) {
                $user->remember_token = Str::random(60);
            }
            $user->save();
            if ($revoke && config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
            }
            Audit::record($actor, 'employee.updated', 'employee', $user->id, $user->branch_id, [
                'from' => $old, 'to' => $user->only(['role', 'branch_id', 'active']), 'access_revoked' => $revoke,
            ]);
            return $user;
        }, 3);
    }

    public function audit(Request $request)
    {
        Access::roles($request->user(), []);
        $filters = $request->validate([
            'action' => 'sometimes|regex:/^[a-z0-9._]+$/|max:50', 'branch' => 'sometimes|integer|exists:branches,id',
            'from' => 'sometimes|date_format:Y-m-d', 'to' => 'sometimes|date_format:Y-m-d|after_or_equal:from',
        ]);
        return DB::table('audit_events')->leftJoin('users', 'users.id', '=', 'audit_events.user_id')
            ->leftJoin('branches', 'branches.id', '=', 'audit_events.branch_id')
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('audit_events.action', 'like', addcslashes($action, '\_%').'%'))
            ->when($filters['branch'] ?? null, fn ($q, $branch) => $q->where('audit_events.branch_id', $branch))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('audit_events.created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('audit_events.created_at', '<=', $to))
            ->orderByDesc('audit_events.created_at')->orderByDesc('audit_events.id')
            ->paginate(30, ['audit_events.id', 'audit_events.action', 'audit_events.subject', 'audit_events.subject_id',
                'audit_events.created_at', 'users.name as actor', 'branches.name as branch']);
    }

    public function site(Request $request)
    {
        Access::roles($request->user(), ['content_manager']);
        $content = DB::table('site_content')->where('key', 'homepage')->first();
        return [
            'published' => $content ? json_decode($content->published, true) : [],
            'draft' => $content?->draft ? json_decode($content->draft, true) : null,
        ];
    }

    public function updateSite(Request $request)
    {
        Access::roles($request->user(), ['content_manager']);
        $data = $request->validate([
            'action' => 'required|in:draft,publish',
            'content' => 'required|array:title,subtitle,collection_heading,story_heading,story_body',
            'content.title' => 'required|string|max:80', 'content.subtitle' => 'required|string|max:240',
            'content.collection_heading' => 'required|string|max:100', 'content.story_heading' => 'required|string|max:100',
            'content.story_body' => 'required|string|max:700',
        ]);
        return DB::transaction(function () use ($request, $data) {
            DB::table('site_content')->insertOrIgnore(['key' => 'homepage', 'published' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            $text = json_encode($data['content'], JSON_THROW_ON_ERROR);
            $fields = $data['action'] === 'publish' ? ['published' => $text, 'draft' => null] : ['draft' => $text];
            DB::table('site_content')->where('key', 'homepage')->update([...$fields, 'updated_at' => now()]);
            Audit::record($request->user(), 'cms.'.$data['action'], 'site_content', 'homepage');
            return $this->site($request);
        });
    }

    private function upsert(Request $request, string $table, array $data, ?int $id)
    {
        return DB::transaction(function () use ($request, $table, $data, $id) {
            $data['updated_at'] = now();
            if ($id) {
                abort_unless(DB::table($table)->where('id', $id)->update($data), 404);
            } else {
                $id = DB::table($table)->insertGetId([...$data, 'created_at' => now()]);
            }
            Audit::record($request->user(), $table.'.saved', $table, $id);
            return DB::table($table)->find($id);
        });
    }
}
