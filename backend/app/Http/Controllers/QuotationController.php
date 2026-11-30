<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Vehicle;
use App\Services\Access;
use App\Services\Audit;
use App\Services\CustomerUpdates;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuotationController extends Controller
{
    public function index(Request $request, int $sale)
    {
        $this->authorizeSale($request, $sale);
        return DB::table('quotations')->where('sale_id', $sale)->orderByDesc('revision')->get()->map($this->resource(...));
    }

    public function issue(Request $request, int $sale)
    {
        $actor = $request->user();
        $this->authorizeSale($request, $sale);
        $data = $request->validate([
            'valid_days' => 'required|integer|min:1|max:90', 'discount' => 'required|integer|min:0|max:1000000000',
            'charges' => 'required|integer|min:0|max:100000000', 'deposit' => 'required|integer|min:0|max:1000000000',
            'terms' => 'required|string|max:3000',
        ]);
        return DB::transaction(function () use ($sale, $actor, $data) {
            $lead = DB::table('sales')->lockForUpdate()->find($sale);
            abort_unless(in_array($lead->status, ['new', 'contacted', 'appointment_scheduled', 'negotiation'], true), 409,
                'Only an open sales inquiry can receive a quote.');
            abort_if(DB::table('quotations')->where('sale_id', $sale)->where('status', 'accepted')->exists(), 409, 'An accepted quotation already exists.');
            $vehicle = Vehicle::findOrFail($lead->vehicle_id);
            abort_unless($vehicle->sale_price > 0 && !in_array($vehicle->status, ['archived', 'sold', 'sale_reserved'], true), 409, 'The vehicle is unavailable for quoting.');
            $total = $vehicle->sale_price - $data['discount'] + $data['charges'];
            abort_if($data['discount'] > $vehicle->sale_price || $total < 1 || $data['deposit'] > $total, 422, 'Check the discount, deposit, and final amount.');
            $revision = 1 + (int) DB::table('quotations')->where('sale_id', $sale)->max('revision');
            DB::table('quotations')->where('sale_id', $sale)->where('status', 'issued')->update(['status' => 'superseded', 'updated_at' => now()]);
            $customer = User::findOrFail($lead->user_id);
            $id = DB::table('quotations')->insertGetId([
                'sale_id' => $sale, 'issued_by' => $actor->id, 'reference' => 'QUO-'.Str::upper(Str::random(12)), 'revision' => $revision,
                'valid_until' => now()->addDays($data['valid_days']), 'created_at' => now(), 'updated_at' => now(),
                'snapshot' => json_encode([
                    'customer' => $customer->name, 'business' => config('autosphere.name'),
                    'branch' => DB::table('branches')->where('id', $lead->branch_id)->value('name'),
                    'vehicle' => "$vehicle->brand $vehicle->model", 'year' => $vehicle->year, 'inventory' => $vehicle->reference,
                    'currency' => config('autosphere.currency'), 'base' => $vehicle->sale_price, 'discount' => (int) $data['discount'],
                    'charges' => (int) $data['charges'], 'deposit' => (int) $data['deposit'], 'total' => $total, 'terms' => $data['terms'],
                ], JSON_THROW_ON_ERROR),
            ]);
            Audit::record($actor, 'quotation.issued', 'quotation', $id, $lead->branch_id);
            CustomerUpdates::record($lead->user_id, 'quotation_ready', ['section' => 'sale', 'id' => $lead->id, 'reference' => $lead->reference]);
            return response()->json($this->resource(DB::table('quotations')->find($id)), 201);
        }, 3);
    }

    public function answer(Request $request, int $sale, int $quotation)
    {
        $lead = $this->authorizeSale($request, $sale);
        $status = $request->validate(['status' => 'required|in:accepted,rejected'])['status'];
        return DB::transaction(function () use ($request, $lead, $quotation, $status) {
            $lead = DB::table('sales')->lockForUpdate()->find($lead->id);
            $record = DB::table('quotations')->where('sale_id', $lead->id)->find($quotation);
            abort_unless($record, 404);
            if ($record->status === $status) {
                return $this->resource($record);
            }
            abort_unless($record->status === 'issued' && CarbonImmutable::parse($record->valid_until)->isFuture()
                && !in_array($lead->status, ['lost', 'reserved', 'sold', 'delivered'], true), 409, 'The quotation is no longer open.');
            if ($status === 'accepted') {
                $price = json_decode($record->snapshot, true, flags: JSON_THROW_ON_ERROR);
                DB::table('sales')->where('id', $lead->id)->update(['agreed_price' => $price['total'], 'updated_at' => now()]);
            }
            DB::table('quotations')->where('id', $quotation)->update(['status' => $status, 'responded_at' => now(), 'updated_at' => now()]);
            Audit::record($request->user(), 'quotation.'.$status, 'quotation', $quotation, $lead->branch_id);
            return $this->resource(DB::table('quotations')->find($quotation));
        }, 3);
    }

    public function download(Request $request, int $sale, int $quotation)
    {
        $this->authorizeSale($request, $sale);
        $record = DB::table('quotations')->where('sale_id', $sale)->find($quotation);
        abort_unless($record, 404);
        $quote = $this->resource($record);
        $pdf = new Dompdf();
        $pdf->loadHtml(view('quotation', compact('quote'))->render());
        $pdf->setPaper('A4');
        $pdf->render();
        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$record->reference.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function authorizeSale(Request $request, int $sale): object
    {
        $actor = $request->user();
        $lead = DB::table('sales')->find($sale);
        abort_unless($lead, 404);
        if ($request->is('api/v1/staff/*')) {
            Access::roles($actor, ['sales_agent', 'branch_manager']);
            Access::branch($actor, $lead->branch_id);
        } else {
            abort_unless($lead->user_id === $actor->id, 404);
        }
        return $lead;
    }

    private function resource(object $record): array
    {
        $expiry = CarbonImmutable::parse($record->valid_until);
        return [
            'id' => $record->id, 'reference' => $record->reference, 'revision' => $record->revision,
            'status' => $record->status === 'issued' && $expiry->isPast() ? 'expired' : $record->status,
            'valid_until' => $expiry->toISOString(),
            'snapshot' => json_decode($record->snapshot, true, flags: JSON_THROW_ON_ERROR),
        ];
    }
}
