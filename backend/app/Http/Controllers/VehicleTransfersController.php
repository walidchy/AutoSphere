<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Services\Access;
use App\Services\VehicleTransfers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VehicleTransfersController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $query = DB::table('vehicle_transfers as transfers')
            ->join('vehicles', 'vehicles.id', '=', 'transfers.vehicle_id')
            ->join('branches as origin', 'origin.id', '=', 'transfers.origin_id')
            ->join('branches as destination', 'destination.id', '=', 'transfers.destination_id')
            ->join('users as employee', 'employee.id', '=', 'transfers.responsible_id')
            ->select('transfers.*', 'vehicles.reference', 'vehicles.brand', 'vehicles.model',
                'origin.name as origin_name', 'destination.name as destination_name', 'employee.name as responsible_name');
        if ($actor->role !== 'owner') {
            $query->where(fn ($scope) => $scope->where('origin_id', $actor->branch_id)->orWhere('destination_id', $actor->branch_id));
        }

        return $query->orderByRaw("CASE WHEN transfers.status IN ('planned', 'in_transit') THEN 0 ELSE 1 END")
            ->orderByDesc('transfers.id')->paginate(20);
    }

    public function vehicles(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $search = $request->validate(['q' => 'nullable|string|max:80'])['q'] ?? '';
        $pattern = '%'.addcslashes($search, '%_\\').'%';

        return Access::scope(Vehicle::query(), $actor)->where('status', 'available')
            ->whereNotIn('id', VehicleTransfers::open()->select('vehicle_id'))
            ->where(fn ($query) => $query->where('reference', 'ilike', $pattern)
                ->orWhereRaw("concat_ws(' ', brand, model) ILIKE ?", [$pattern]))
            ->orderBy('reference')->limit(30)->get(['id', 'branch_id', 'reference', 'brand', 'model']);
    }

    public function store(Request $request, VehicleTransfers $transfers)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $data = $request->validate([
            'vehicle_id' => 'required|integer|min:1', 'destination_id' => 'required|integer|min:1',
            'starts_at' => 'required|string|size:16', 'ends_at' => 'required|string|size:16',
            'cost' => 'required|integer|min:0|max:100000000',
        ]);

        return response()->json($transfers->plan($actor, $data), 201);
    }

    public function transition(Request $request, int $transfer, VehicleTransfers $transfers)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $data = $request->validate([
            'status' => 'required|in:in_transit,arrived,cancelled',
            'condition' => 'required_if:status,arrived|nullable|string|max:1500',
        ]);

        return $transfers->transition($actor, $transfer, $data['status'], $data['condition'] ?? null);
    }
}
