<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Services\Access;
use App\Services\Audit;
use App\Services\Availability;
use App\Services\RentalDates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SalesController extends Controller
{
    private const NEXT = [
        'new' => ['contacted', 'appointment_scheduled', 'lost'],
        'contacted' => ['appointment_scheduled', 'negotiation', 'lost'],
        'appointment_scheduled' => ['contacted', 'negotiation', 'lost'],
        'negotiation' => ['reserved', 'lost'],
        'reserved' => ['sold', 'lost'],
        'sold' => ['delivered'],
    ];

    public function index(Request $request)
    {
        $query = DB::table('sales')->join('vehicles', 'vehicles.id', '=', 'sales.vehicle_id')->select('sales.*', 'vehicles.brand', 'vehicles.model');
        if ($request->is('api/v1/staff/*')) {
            Access::roles($request->user(), ['branch_manager', 'sales_agent']);
            Access::scope($query, $request->user(), 'sales.branch_id');
        } else {
            $query->where('sales.user_id', $request->user()->id);
        }
        return $query->latest('sales.created_at')->orderByDesc('sales.id')->paginate(25);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->role === 'customer', 403);
        $data = $request->validate([
            'vehicle_id' => 'required|integer', 'kind' => 'required|in:inquiry,quotation,test_drive,viewing,offer',
            'message' => 'nullable|string|max:2000',
        ]);
        $lead = DB::transaction(function () use ($data, $request) {
            $vehicle = Vehicle::listed()->lockForUpdate()->findOrFail($data['vehicle_id']);
            abort_unless($vehicle->sale_price > 0 && $vehicle->status !== 'sale_reserved', 409, 'This vehicle is unavailable for purchase inquiries.');
            $existing = DB::table('sales')->where('vehicle_id', $vehicle->id)->where('user_id', $request->user()->id)
                ->where('kind', $data['kind'])->whereNotIn('status', ['lost', 'delivered'])->first();
            if ($existing) {
                return $existing;
            }
            $id = DB::table('sales')->insertGetId([...$data, 'reference' => 'SALE-'.Str::upper(Str::random(10)),
                'user_id' => $request->user()->id, 'branch_id' => $vehicle->branch_id, 'created_at' => now(), 'updated_at' => now()]);
            Audit::record($request->user(), 'sales.inquiry', 'sale', $id, $vehicle->branch_id);
            return DB::table('sales')->find($id);
        });
        return response()->json($lead, 201);
    }

    public function transition(Request $request, int $sale, Availability $availability)
    {
        $actor = $request->user();
        Access::roles($actor, ['branch_manager', 'sales_agent']);
        $data = $request->validate([
            'status' => 'required|in:contacted,appointment_scheduled,negotiation,reserved,sold,delivered,lost',
            'appointment_at' => 'required_if:status,appointment_scheduled|nullable|string|size:16',
            'agreed_price' => 'required_if:status,reserved|nullable|integer|min:1|max:1000000000',
            'paperwork_verified' => 'required_if:status,sold|boolean',
        ]);
        $initial = DB::table('sales')->find($sale);
        abort_unless($initial, 404);
        Access::branch($actor, $initial->branch_id);
        return DB::transaction(function () use ($sale, $initial, $data, $actor, $availability) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($initial->vehicle_id);
            $lead = DB::table('sales')->lockForUpdate()->find($sale);
            $next = $data['status'];
            abort_unless(in_array($next, self::NEXT[$lead->status] ?? [], true), 409, 'This sales transition is unavailable.');
            $availability->expire($vehicle);
            $updates = ['status' => $next, 'updated_at' => now()];
            if ($lead->status === 'appointment_scheduled') {
                DB::table('allocations')->where('sale_id', $sale)->delete();
            }
            if ($next === 'appointment_scheduled') {
                abort_unless($vehicle->status === 'available', 409, 'The vehicle cannot be scheduled now.');
                $start = RentalDates::parse($data['appointment_at'], 'appointment_at');
                abort_if($start->isPast(), 422, 'Choose a future appointment.');
                $dates = new RentalDates($start, $start->addHour());
                $availability->ensure($vehicle, $dates);
                DB::table('allocations')->insert(['vehicle_id' => $vehicle->id, 'sale_id' => $sale,
                    'kind' => 'appointment', 'starts_at' => $dates->start, 'ends_at' => $dates->end->addMinutes($vehicle->buffer_minutes),
                    'created_at' => now(), 'updated_at' => now()]);
                $updates['appointment_at'] = $start;
            }
            if ($next === 'reserved') {
                $accepted = DB::table('quotations')->where('sale_id', $sale)->where('status', 'accepted')->value('snapshot');
                abort_if($accepted && json_decode($accepted, true, flags: JSON_THROW_ON_ERROR)['total'] !== (int) $data['agreed_price'],
                    422, 'Use the total from the accepted quotation.');
                abort_unless($vehicle->status === 'available', 409, 'The vehicle cannot be reserved for sale.');
                abort_if(DB::table('allocations')->where('vehicle_id', $vehicle->id)->where('ends_at', '>', now())->exists(),
                    409, 'Resolve future rentals, maintenance and appointments before reserving this sale.');
                $vehicle->update(['status' => 'sale_reserved']);
                $updates['agreed_price'] = $data['agreed_price'];
            }
            if ($lead->status === 'reserved' && in_array($next, ['sold', 'lost'], true)) {
                Access::roles($actor, ['branch_manager']);
                abort_if($next === 'sold' && !($data['paperwork_verified'] ?? false), 422, 'Verify the completed sale paperwork.');
                abort_unless($vehicle->status === 'sale_reserved', 409, 'The vehicle is unavailable for this transition.');
                $vehicle->update(['status' => $next === 'sold' ? 'sold' : 'available']);
            }
            DB::table('sales')->where('id', $sale)->update($updates);
            Audit::record($actor, 'sales.'.$next, 'sale', $sale, $lead->branch_id);
            return DB::table('sales')->find($sale);
        }, 3);
    }
}
