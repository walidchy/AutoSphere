<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Vehicle;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExpensesController extends Controller
{
    public function index(Request $request)
    {
        Access::roles($request->user(), ['accountant', 'branch_manager']);
        return Access::scope(DB::table('expenses'), $request->user())->orderByDesc('spent_on')->orderByDesc('id')->paginate(25);
    }

    public function create(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['accountant', 'branch_manager']);
        $data = $request->validate([
            'request_key' => 'required|uuid', 'branch_id' => 'required|integer|exists:branches,id', 'vehicle_id' => 'nullable|integer',
            'spent_on' => 'required|date_format:Y-m-d|before_or_equal:today',
            'amount' => 'required|integer|min:1|max:1000000000',
            'category' => 'required|in:vehicle,maintenance,insurance,fuel,cleaning,staff,advertising,rent,software,transport,equipment,other',
            'description' => 'required|string|max:255', 'supplier' => 'nullable|string|max:120',
        ]);
        Access::branch($actor, (int) $data['branch_id']);
        return DB::transaction(function () use ($actor, $data) {
            User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if (!empty($data['vehicle_id'])) {
                abort_unless(Vehicle::whereKey($data['vehicle_id'])->where('branch_id', $data['branch_id'])->exists(), 422, 'Choose a vehicle belonging to this branch.');
            }
            $previous = DB::table('expenses')->where('user_id', $actor->id)->where('request_key', $data['request_key'])->first();
            if ($previous) {
                foreach ($data as $field => $value) {
                    abort_unless((string) $previous->{$field} === (string) $value, 409, 'This expense reference has different details.');
                }
                return response()->json($previous);
            }
            $id = DB::table('expenses')->insertGetId([...$data, 'currency' => config('autosphere.currency'),
                'user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            Audit::record($actor, 'expense.created', 'expense', $id, $data['branch_id']);
            return response()->json(DB::table('expenses')->find($id), 201);
        }, 3);
    }

    public function review(Request $request, int $expense)
    {
        $actor = $request->user();
        Access::roles($actor, ['accountant']);
        $status = $request->validate(['status' => 'required|in:approved,rejected'])['status'];
        return DB::transaction(function () use ($actor, $expense, $status) {
            $record = DB::table('expenses')->lockForUpdate()->find($expense);
            abort_unless($record, 404);
            Access::branch($actor, $record->branch_id);
            abort_unless($record->status === 'pending', 409, 'This expense has already been reviewed.');
            DB::table('expenses')->where('id', $expense)->update(['status' => $status, 'approved_by' => $actor->id, 'approved_at' => now(), 'updated_at' => now()]);
            Audit::record($actor, 'expense.'.$status, 'expense', $expense, $record->branch_id);
            return DB::table('expenses')->find($expense);
        }, 3);
    }
}
