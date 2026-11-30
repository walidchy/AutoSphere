<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Services\Availability;
use App\Services\Bookings;
use App\Services\RentalDates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    public function metadata()
    {
        $home = DB::table('site_content')->where('key', 'homepage')->value('published');
        return [
            'branches' => DB::table('branches')->where('active', true)->orderBy('id')->get(),
            'categories' => DB::table('categories')->orderBy('name')->get(),
            'brands' => Vehicle::listed()->distinct()->orderBy('brand')->pluck('brand'),
            'currency' => config('autosphere.currency'), 'timezone' => config('autosphere.timezone'),
            'utc_offset_seconds' => now(config('autosphere.timezone'))->getOffset(),
            'business_date' => now(config('autosphere.timezone'))->toDateString(),
            'demo' => config('autosphere.demo'), 'terms' => config('autosphere.rent_terms'),
            'homepage' => $home ? json_decode($home, true, flags: JSON_THROW_ON_ERROR) : [],
        ];
    }

    public function index(Request $request)
    {
        $data = $request->validate([
            'mode' => 'sometimes|in:rent,buy', 'q' => 'sometimes|string|max:80',
            'brand' => 'sometimes|string|max:80', 'year' => 'sometimes|integer|min:1900|max:2100',
            'branch' => 'sometimes|integer|min:1', 'category' => 'sometimes|integer|min:1',
            'fuel' => 'sometimes|string|max:40', 'transmission' => 'sometimes|string|max:40',
            'condition' => 'sometimes|in:new,used', 'seats' => 'sometimes|integer|min:1|max:100',
            'max_mileage' => 'sometimes|integer|min:0|max:3000000',
            'min_price' => 'sometimes|integer|min:0|max:1000000000', 'max_price' => 'sometimes|integer|min:0|max:1000000000',
            'starts_at' => 'required_with:ends_at|string|size:16', 'ends_at' => 'required_with:starts_at|string|size:16',
            'featured' => 'sometimes|boolean', 'sort' => 'sometimes|in:recommended,price_asc,price_desc,newest',
            'page' => 'sometimes|integer|min:1|max:1000', 'per_page' => 'sometimes|integer|min:1|max:40',
        ]);
        $query = Vehicle::listed();
        $mode = $data['mode'] ?? null;
        $price = $mode === 'buy' ? 'sale_price' : 'daily_rate';
        if ($mode) {
            $query->where($price, '>', 0)->where('status', '!=', 'sale_reserved');
        }
        foreach (['branch' => 'branch_id', 'category' => 'category_id', 'brand' => 'brand', 'year' => 'year', 'fuel' => 'fuel',
            'transmission' => 'transmission', 'condition' => 'condition', 'seats' => 'seats', 'featured' => 'featured'] as $filter => $column) {
            if (isset($data[$filter])) {
                $query->where($column, $data[$filter]);
            }
        }
        foreach (['min_price' => [$price, '>='], 'max_price' => [$price, '<='], 'max_mileage' => ['mileage', '<=']] as $filter => [$column, $operator]) {
            if (isset($data[$filter])) {
                $query->where($column, $operator, $data[$filter]);
            }
        }
        if (isset($data['q'])) {
            $search = addcslashes(strtolower($data['q']), '\\%_');
            $query->whereRaw("lower(brand || ' ' || model) like ?", ['%'.$search.'%']);
        }
        if (isset($data['starts_at'], $data['ends_at'])) {
            $dates = RentalDates::from($data);
            $query->where('daily_rate', '>', 0)->whereIn('status', ['available', 'rented', 'cleaning'])
                ->whereNotExists(function ($query) use ($dates) {
                    $query->selectRaw('1')->from('allocations')->whereColumn('allocations.vehicle_id', 'vehicles.id')
                        ->where('ends_at', '>', $dates->start)
                        ->whereRaw("allocations.starts_at < CAST(? AS timestamptz) + vehicles.buffer_minutes * INTERVAL '1 minute'", [$dates->end])
                        ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
                })->whereNotExists(fn ($query) => $query->selectRaw('1')->from('bookings')
                    ->whereColumn('bookings.vehicle_id', 'vehicles.id')->whereIn('status', Availability::OUT)->where('ends_at', '<=', now()));
        }
        match ($data['sort'] ?? 'recommended') {
            'price_asc' => $query->orderBy($price),
            'price_desc' => $query->orderByRaw($price.' DESC NULLS LAST'),
            'newest' => $query->orderByDesc('year'),
            default => $query->orderByDesc('featured'),
        };
        return $query->orderBy('id')->paginate($data['per_page'] ?? 12);
    }

    public function show(string $slug)
    {
        $vehicle = Vehicle::listed()->where('slug', $slug)->firstOrFail();
        return [
            'vehicle' => $vehicle,
            'options' => DB::table('rental_options')->where('active', true)
                ->where(fn ($query) => $query->whereNull('category_id')->orWhere('category_id', $vehicle->category_id))->orderBy('id')->get(),
            'busy' => DB::table('allocations')->where('vehicle_id', $vehicle->id)->where('ends_at', '>', now())
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->orderBy('starts_at')->limit(40)->get(['starts_at', 'ends_at']),
        ];
    }

    public function estimate(Request $request, Bookings $bookings)
    {
        return $bookings->estimate($request->validate([
            'vehicle_id' => 'required|integer|min:1', 'branch_id' => 'required|integer|min:1',
            'return_branch_id' => 'required|integer|min:1', 'starts_at' => 'required|string|size:16', 'ends_at' => 'required|string|size:16',
            'options' => 'sometimes|array|list|max:12', 'options.*' => 'required|integer|min:1|distinct',
            'coupon' => 'nullable|alpha_dash:ascii|max:32',
        ]), $request->user('sanctum'));
    }
}
