<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    public function favorites(Request $request)
    {
        return Vehicle::listed()->with('primaryPhoto')->whereIn('id', fn ($query) => $query->select('vehicle_id')->from('favorites')
            ->where('user_id', $request->user()->id))->orderBy('id')->get();
    }

    public function addFavorite(Request $request, Vehicle $vehicle)
    {
        abort_unless(Vehicle::listed()->whereKey($vehicle->id)->exists(), 404);
        DB::table('favorites')->insertOrIgnore(['vehicle_id' => $vehicle->id, 'user_id' => $request->user()->id]);
        return response()->noContent();
    }

    public function removeFavorite(Request $request, Vehicle $vehicle)
    {
        DB::table('favorites')->where('vehicle_id', $vehicle->id)->where('user_id', $request->user()->id)->delete();
        return response()->noContent();
    }

    public function subscribe(Request $request)
    {
        $email = strtolower($request->validate(['email' => 'required|email|max:254'])['email']);
        DB::table('newsletter_subscriptions')->insertOrIgnore(['email' => $email, 'created_at' => now(), 'updated_at' => now()]);
        return response()->noContent();
    }
}
