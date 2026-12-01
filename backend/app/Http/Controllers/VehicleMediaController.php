<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Models\Vehicle;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VehicleMediaController extends Controller
{
    public function show(Request $request, Vehicle $vehicle)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        Access::branch($actor, $vehicle->branch_id);

        return $vehicle->gallery()->get()->map(fn (MediaAsset $image) => $image->photo(preview: true));
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $actor = $request->user();
        Access::roles($actor, ['fleet_manager', 'branch_manager']);
        $ids = $request->validate(['images' => 'present|array|list|max:12', 'images.*' => 'required|uuid|distinct'])['images'];

        return DB::transaction(function () use ($actor, $vehicle, $ids) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($vehicle->id);
            Access::branch($actor, $vehicle->branch_id);
            $previous = $vehicle->gallery()->pluck('media_assets.id')->all();
            $assets = MediaAsset::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($ids as $id) {
                $image = $assets->get($id);
                abort_unless($image && (in_array($id, $previous, true) || $image->branch_id === $vehicle->branch_id
                    || ($actor->role === 'owner' && $image->branch_id === null)), 422, 'Choose images available to this vehicle’s branch.');
            }
            DB::table('vehicle_media')->where('vehicle_id', $vehicle->id)->delete();
            $positioned = [];
            foreach ($ids as $position => $id) {
                $positioned[] = ['vehicle_id' => $vehicle->id, 'media_asset_id' => $id, 'position' => $position];
            }
            DB::table('vehicle_media')->insert($positioned);
            Audit::record($actor, 'media.gallery_saved', 'vehicle', $vehicle->id, $vehicle->branch_id);

            return $vehicle->gallery()->get()->map(fn (MediaAsset $image) => $image->photo(preview: true));
        });
    }
}
