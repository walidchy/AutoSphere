<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeliveryZonesController extends Controller
{
    public function index(Request $request)
    {
        Access::roles($request->user(), []);

        return DB::table('delivery_zones')->orderBy('branch_id')->orderBy('name')->paginate(25);
    }

    public function save(Request $request, ?int $id = null)
    {
        $actor = $request->user();
        Access::roles($actor, []);
        $data = $request->validate([
            'branch_id' => 'required|integer|exists:branches,id', 'name' => [
                'required', 'string', 'max:100', Rule::unique('delivery_zones')->where('branch_id', (int) $request->integer('branch_id'))->ignore($id),
            ],
            'postal_prefix' => 'required|string|regex:/^\d{2,5}$/D',
            'delivery_fee' => 'present|nullable|integer|min:0|max:10000000',
            'collection_fee' => 'present|nullable|integer|min:0|max:10000000',
            'travel_minutes' => 'required|integer|min:5|max:240', 'active' => 'required|boolean',
        ]);
        abort_if($data['delivery_fee'] === null && $data['collection_fee'] === null, 422, __('autosphere.transport_fee_required'));

        return DB::transaction(function () use ($actor, $id, $data) {
            $row = DB::table('delivery_zones');
            if ($id !== null) {
                abort_unless((clone $row)->where('id', $id)->update([...$data, 'updated_at' => now()]), 404);
            } else {
                $id = $row->insertGetId([...$data, 'created_at' => now(), 'updated_at' => now()]);
            }
            Audit::record($actor, 'delivery_zone.saved', 'delivery_zone', $id, (int) $data['branch_id']);

            return $row->find($id);
        }, 3);
    }
}
