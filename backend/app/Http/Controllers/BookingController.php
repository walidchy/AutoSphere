<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookingRequest;
use App\Models\Booking;
use App\Models\User;
use App\Services\Access;
use App\Services\BookingChanges;
use App\Services\Bookings;
use App\Services\Finance;
use App\Services\RentalDates;
use App\Services\RentalWorkflow;
use App\Services\RentalTransport;
use App\Services\TransportWorkflow;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    public function create(BookingRequest $request, Bookings $bookings)
    {
        $actor = $request->user();
        $data = $request->validated();
        $customer = $actor;
        if ($request->is('api/v1/staff/*')) {
            Access::roles($actor, ['branch_manager', 'rental_agent']);
            $customer = User::where('role', 'customer')->findOrFail($data['customer_id'] ?? 0);
            abort_unless($actor->role === 'owner' || $customer->email === strtolower($data['customer_email'] ?? '')
                || Booking::where('user_id', $customer->id)->where('branch_id', $actor->branch_id)->exists(), 404);
        } else {
            abort_unless($actor->role === 'customer', 403);
        }
        $booking = $bookings->create($actor, $customer, $data);
        return response()->json($booking->load('vehicle'), $booking->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request)
    {
        $query = Booking::with('vehicle');
        if ($request->is('api/v1/staff/*')) {
            Access::roles($request->user(), ['branch_manager', 'rental_agent', 'accountant', 'support']);
            $user = $request->user();
            if ($user->role !== 'owner') {
                $query->where(fn ($branch) => $branch->where('branch_id', $user->branch_id ?? -1)
                    ->orWhere('return_branch_id', $user->branch_id ?? -1));
            }
        } else {
            $query->where('user_id', $request->user()->id);
        }
        $filters = $request->validate(['status' => 'sometimes|string|max:32', 'transport' => 'sometimes|boolean']);
        $status = $filters['status'] ?? null;
        if ($status) {
            $query->where('status', $status);
        }
        if ($filters['transport'] ?? false) {
            $query->whereNotNull('transport_addresses');
        }
        return $query->latest()->orderByDesc('id')->paginate(25);
    }

    public function show(Request $request, Booking $booking, Finance $finance)
    {
        $this->authorizeBooking($request, $booking);
        return [
            'booking' => $booking->load('vehicle'),
            'transport' => RentalTransport::visibleDetails($request->user(), $booking),
            'business_dates' => [
                'starts_at' => $booking->starts_at->setTimezone(config('autosphere.timezone'))->format('Y-m-d\TH:i'),
                'ends_at' => $booking->ends_at->setTimezone(config('autosphere.timezone'))->format('Y-m-d\TH:i'),
            ],
            'events' => DB::table('booking_events')->where('booking_id', $booking->id)->oldest()->get(['from_status', 'to_status', 'created_at']),
            'balance' => $finance->balances($booking),
            'invoice' => DB::table('invoices')->where('booking_id', $booking->id)->value('reference'),
            'changes' => DB::table('booking_changes')->where('booking_id', $booking->id)->orderByDesc('id')->limit(10)
                ->get(['id', 'starts_at', 'ends_at', 'reason', 'status', 'proposal', 'review_notes'])
                ->map(fn ($change) => ['id' => $change->id, 'starts_at' => $change->starts_at, 'ends_at' => $change->ends_at,
                    'reason' => $change->reason, 'status' => $change->status, 'review_notes' => $change->review_notes,
                    'price' => json_decode($change->proposal, true, flags: JSON_THROW_ON_ERROR)]),
        ];
    }

    public function quoteChange(Request $request, Booking $booking, BookingChanges $changes)
    {
        $this->authorizeBooking($request, $booking);
        $data = $request->validate(['starts_at' => 'required|string|size:16', 'ends_at' => 'required|string|size:16']);
        return $changes->quote($booking, $booking->vehicle, RentalDates::from($data, future: false));
    }

    public function requestChange(Request $request, Booking $booking, BookingChanges $changes)
    {
        $this->authorizeBooking($request, $booking);
        $data = $request->validate(['starts_at' => 'required|string|size:16', 'ends_at' => 'required|string|size:16',
            'reason' => 'required|string|max:255', 'expected_total' => 'required|integer|min:0']);
        $change = $changes->request($request->user(), $booking, $data);
        return response()->json(['id' => $change->id, 'status' => $change->status], 201);
    }

    public function reviewChange(Request $request, Booking $booking, int $change, BookingChanges $changes)
    {
        $this->authorizeBooking($request, $booking);
        Access::roles($request->user(), ['rental_agent', 'branch_manager']);
        Access::branch($request->user(), $booking->branch_id);
        $data = $request->validate(['status' => 'required|in:approved,rejected', 'review_notes' => 'required_if:status,rejected|nullable|string|max:255']);
        $result = $changes->review($request->user(), $booking, $change, $data);
        return ['id' => $result->id, 'status' => $result->status];
    }

    public function transition(Request $request, Booking $booking, RentalWorkflow $workflow)
    {
        $data = $request->validate([
            'status' => 'required|in:confirmed,rejected,cancelled,ready_for_pickup,active_rental,overdue,returned,under_inspection,completed,no_show',
            'reason' => 'required_if:status,rejected,cancelled,no_show|nullable|string|max:255',
            'odometer' => 'required_if:status,active_rental,returned|integer|min:0|max:3000000',
            'energy' => 'required_if:status,active_rental,returned|integer|min:0|max:100',
            'identity_verified' => 'accepted_if:status,active_rental',
            'contract_accepted' => 'accepted_if:status,active_rental',
            'acknowledged' => 'accepted_if:status,active_rental,returned',
            'condition' => 'required_if:status,active_rental,returned|nullable|string|max:1000',
            'vehicle_status' => 'required_if:status,completed|in:available,cleaning,maintenance',
        ]);
        $status = $data['status'];
        unset($data['status']);
        return $workflow->transition($request->user(), $booking, $status, $data);
    }

    public function payment(Request $request, Booking $booking, Finance $finance)
    {
        $data = $request->validate([
            'request_key' => 'required|uuid', 'amount' => 'required|integer|min:1|max:1000000000',
            'type' => 'required|in:rental_payment,rental_refund,deposit_collection,deposit_release',
            'method' => 'required|in:cash,bank_transfer',
            'reason' => 'required_if:type,rental_refund,deposit_release|nullable|string|max:255',
        ]);
        return response()->json($finance->record($request->user(), $booking, $data), 200);
    }

    public function transport(Request $request, Booking $booking, TransportWorkflow $workflow)
    {
        $data = $request->validate([
            'action' => 'required|in:dispatch,recover,collect',
            'odometer' => 'required_if:action,collect|integer|min:0|max:3000000',
            'energy' => 'required_if:action,collect|integer|min:0|max:100',
            'condition' => 'required_if:action,collect|string|max:1000',
            'acknowledged' => 'accepted_if:action,collect',
        ]);

        return $workflow->record($request->user(), $booking, $data);
    }

    public function invoice(Request $request, Booking $booking)
    {
        $this->authorizeBooking($request, $booking);
        $invoice = DB::table('invoices')->where('booking_id', $booking->id)->first();
        abort_unless($invoice, 404);
        $snapshot = json_decode($invoice->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $pdf = new Dompdf();
        $pdf->loadHtml(view('invoice', compact('invoice', 'snapshot'))->render());
        $pdf->setPaper('A4');
        $pdf->render();
        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$invoice->reference.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function authorizeBooking(Request $request, Booking $booking): void
    {
        $user = $request->user();
        if ($request->is('api/v1/staff/*')) {
            Access::roles($user, ['branch_manager', 'rental_agent', 'accountant', 'support']);
            Access::booking($user, $booking);
        } else {
            abort_unless($user->id === $booking->user_id, 404);
        }
    }
}
