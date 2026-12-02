<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Services\Access;
use App\Services\MaintenanceOrders;
use App\Services\VehicleTransfers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MaintenanceController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $data = $request->validate([
            'vehicle' => 'sometimes|integer|min:1', 'branch' => 'sometimes|integer|min:1', 'order' => 'sometimes|integer|min:1',
            'status' => ['sometimes', Rule::in(MaintenanceOrders::STATUS)],
        ]);
        if (isset($data['branch'])) {
            Access::branch($actor, (int) $data['branch']);
        }
        $scope = Access::scope(DB::table('maintenance_work_orders as orders'), $actor, 'orders.branch_id')
            ->when($data['vehicle'] ?? null, fn ($q, $vehicle) => $q->where('orders.vehicle_id', $vehicle))
            ->when($data['branch'] ?? null, fn ($q, $branch) => $q->where('orders.branch_id', $branch));
        $costs = (clone $scope)->where('orders.status', 'completed')->selectRaw('currency, SUM(parts_cost + labor_cost) as total')
            ->groupBy('currency')->orderBy('currency')->get()->map(fn ($row) => ['currency' => $row->currency, 'total' => (int) $row->total]);
        $orders = $scope->join('vehicles', 'vehicles.id', '=', 'orders.vehicle_id')
            ->join('branches', 'branches.id', '=', 'orders.branch_id')
            ->leftJoin('users as approver', 'approver.id', '=', 'orders.released_by')
            ->when($data['order'] ?? null, fn ($q, $id) => $q->where('orders.id', $id))
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('orders.status', $status))
            ->select('orders.*', 'vehicles.reference', 'vehicles.brand', 'vehicles.model', 'vehicles.mileage',
                'branches.name as branch_name', 'approver.name as released_by_name')
            ->orderByRaw("CASE orders.status WHEN 'in_progress' THEN 0 WHEN 'planned' THEN 1 ELSE 2 END")
            ->orderByDesc('orders.id')->paginate(15);

        return ['costs' => $costs, ...$orders->toArray()];
    }

    public function vehicles(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $data = $request->validate(['q' => 'nullable|string|max:80', 'vehicle' => 'sometimes|integer|min:1']);
        $pattern = '%'.addcslashes($data['q'] ?? '', '%_\\').'%';

        return Access::scope(Vehicle::query(), $actor)
            ->whereIn('status', [...MaintenanceOrders::ELIGIBLE_STATES, 'rented'])
            ->whereNotIn('id', VehicleTransfers::open()->select('vehicle_id'))
            ->when($data['vehicle'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->where(fn ($q) => $q->where('reference', 'ilike', $pattern)->orWhereRaw("concat_ws(' ', brand, model) ILIKE ?", [$pattern]))
            ->orderBy('reference')->limit(35)->get(['id', 'branch_id', 'reference', 'brand', 'model']);
    }

    public function store(Request $request, MaintenanceOrders $orders)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $data = $request->validate([
            'vehicle_id' => 'required|integer|min:1', 'kind' => ['required', Rule::in(MaintenanceOrders::KINDS)],
            'title' => 'required|string|max:150', 'provider' => 'nullable|string|max:150',
            'starts_at' => 'required|string|size:16', 'ends_at' => 'required|string|size:16',
        ]);

        return response()->json($orders->plan($actor, $data), 201);
    }

    public function transition(Request $request, int $order, MaintenanceOrders $orders)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $data = $request->validate([
            'status' => 'required|in:in_progress,completed,cancelled',
            'closure_notes' => 'required_if:status,completed,cancelled|nullable|string|max:3000',
            'inspection_passed' => 'accepted_if:status,completed',
            'completed_mileage' => 'required_if:status,completed|integer|min:0|max:3000000',
            'parts_cost' => 'required_if:status,completed|integer|min:0|max:100000000',
            'labor_cost' => 'required_if:status,completed|integer|min:0|max:100000000',
            'next_service_mileage' => 'nullable|integer|min:1|max:3000000',
            'next_service_on' => 'nullable|date_format:Y-m-d',
        ]);

        return $orders->transition($actor, $order, $data);
    }
}
