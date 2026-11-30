<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\Audit;
use App\Services\RentalDates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    public function publicIndex()
    {
        return DB::table('promotions')->where('active', true)->where('public', true)
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())->orderBy('ends_at')
            ->get(['code', 'name', 'type', 'value', 'minimum_days', 'minimum_base', 'branch_id', 'category_id', 'vehicle_id', 'ends_at']);
    }

    public function index(Request $request)
    {
        Access::roles($request->user(), []);
        return DB::table('promotions')->orderByDesc('id')->paginate(25);
    }

    public function save(Request $request, ?int $id = null)
    {
        $actor = $request->user();
        Access::roles($actor, []);
        if (is_string($request->input('code'))) {
            $request->merge(['code' => strtoupper($request->input('code'))]);
        }
        $data = $request->validate([
            'code' => ['required', 'alpha_dash:ascii', 'max:32', Rule::unique('promotions')->ignore($id)],
            'name' => 'required|string|max:100', 'type' => 'required|in:fixed,percent',
            'value' => ['required', 'integer', 'min:1', $request->input('type') === 'percent' ? 'max:100' : 'max:100000000'],
            'branch_id' => 'nullable|integer|exists:branches,id', 'category_id' => 'nullable|integer|exists:categories,id',
            'vehicle_id' => 'nullable|integer|exists:vehicles,id',
            'starts_at' => 'required|string|size:16', 'ends_at' => 'required|string|size:16',
            'minimum_days' => 'required|integer|min:1|max:366', 'minimum_base' => 'required|integer|min:0|max:100000000',
            'max_uses' => 'nullable|integer|min:1|max:100000', 'max_per_customer' => 'nullable|integer|min:1|max:100000',
            'active' => 'required|boolean', 'public' => 'required|boolean',
        ]);
        $dates = RentalDates::from($data, false);
        return DB::transaction(function () use ($actor, $data, $dates, $id) {
            $values = [...$data, 'starts_at' => $dates->start, 'ends_at' => $dates->end, 'updated_at' => now()];
            if ($id) {
                abort_unless(DB::table('promotions')->where('id', $id)->update($values), 404);
            } else {
                $id = DB::table('promotions')->insertGetId([...$values, 'created_at' => now()]);
            }
            Audit::record($actor, 'promotion.saved', 'promotion', $id, $data['branch_id'] ?? null);
            return DB::table('promotions')->find($id);
        });
    }
}
