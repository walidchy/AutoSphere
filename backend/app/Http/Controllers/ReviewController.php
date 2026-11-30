<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Vehicle;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    public function published(Request $request)
    {
        $slug = $request->validate(['vehicle' => 'sometimes|alpha_dash:ascii|max:100'])['vehicle'] ?? null;
        return DB::table('reviews')->join('vehicles', 'vehicles.id', '=', 'reviews.vehicle_id')
            ->where('reviews.status', 'approved')->where('vehicles.published', true)
            ->whereNotIn('vehicles.status', ['sold', 'archived'])
            ->when($slug, fn ($query) => $query->where('vehicles.slug', $slug))
            ->orderByDesc('reviews.created_at')->orderByDesc('reviews.id')->limit(6)
            ->get(['reviews.id', 'reviews.rating', 'reviews.body', 'reviews.demo', 'vehicles.brand', 'vehicles.model']);
    }

    public function create(Request $request, Booking $booking)
    {
        $actor = $request->user();
        abort_unless($actor->id === $booking->user_id, 404);
        abort_unless($booking->status === 'completed', 409, 'Reviews are available after a completed rental.');
        $data = $request->validate(['rating' => 'required|integer|min:1|max:5', 'body' => 'required|string|min:8|max:1500']);
        $inserted = DB::table('reviews')->insertOrIgnore([
            ...$data, 'booking_id' => $booking->id, 'user_id' => $actor->id, 'vehicle_id' => $booking->vehicle_id,
            'branch_id' => $booking->branch_id, 'demo' => config('autosphere.demo'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($inserted, 409, 'This completed rental already has a review.');
        return response()->json(['status' => 'pending'], 201);
    }

    public function index(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, ['content_manager', 'branch_manager']);
        $query = DB::table('reviews')->join('vehicles', 'vehicles.id', '=', 'reviews.vehicle_id')
            ->select('reviews.id', 'reviews.rating', 'reviews.body', 'reviews.demo', 'reviews.status', 'vehicles.brand', 'vehicles.model');
        if ($actor->role === 'branch_manager') {
            Access::scope($query, $actor, 'reviews.branch_id');
        }
        return $query->orderByDesc('reviews.id')->paginate(25);
    }

    public function moderate(Request $request, int $review)
    {
        $actor = $request->user();
        Access::roles($actor, ['content_manager', 'branch_manager']);
        $status = $request->validate(['status' => 'required|in:approved,rejected'])['status'];
        return DB::transaction(function () use ($actor, $review, $status) {
            $record = DB::table('reviews')->lockForUpdate()->find($review);
            abort_unless($record, 404);
            if ($actor->role === 'branch_manager') {
                Access::branch($actor, $record->branch_id);
            }
            DB::table('reviews')->where('id', $review)->update(['status' => $status, 'updated_at' => now()]);
            Audit::record($actor, 'review.'.$status, 'review', $review, $record->branch_id);
            return ['status' => $status];
        });
    }
}
