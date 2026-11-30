<?php

namespace App\Services;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SaleFinance
{
    public function balance(object $sale): array
    {
        $totals = DB::table('sale_payments')->where('sale_id', $sale->id)->groupBy('type')
            ->selectRaw('type, sum(amount) as value')->pluck('value', 'type');
        $paid = (int) ($totals['deposit'] ?? 0) + (int) ($totals['balance'] ?? 0) - (int) ($totals['refund'] ?? 0);
        return [
            'receipts' => $paid,
            'due' => max(0, (int) $sale->agreed_price - $paid),
            'deposit_due' => max(0, (int) $sale->required_deposit - $paid),
        ];
    }

    public function record(User $actor, int $saleId, array $data): object
    {
        return DB::transaction(function () use ($actor, $saleId, $data) {
            $sale = DB::table('sales')->lockForUpdate()->find($saleId);
            abort_unless($sale, 404);
            Access::branch($actor, $sale->branch_id);
            $refund = $data['type'] === 'refund';
            Access::roles($actor, $refund ? ['accountant'] : ['accountant', 'branch_manager']);

            $previous = DB::table('sale_payments')->where('sale_id', $saleId)->where('request_key', $data['request_key'])->first();
            if ($previous) {
                abort_unless($previous->type === $data['type'] && $previous->method === $data['method']
                    && $previous->amount === (int) $data['amount'] && $previous->reason === ($data['reason'] ?? null),
                    409, 'This sales payment reference has different details.');
                return $previous;
            }
            $valid = $refund ? ['reserved', 'sold', 'delivered'] : ['reserved'];
            abort_unless(in_array($sale->status, $valid, true), 409, 'This sale cannot accept that transaction.');
            $balance = $this->balance($sale);
            $limit = match ($data['type']) {
                'refund' => $balance['receipts'],
                'deposit' => $sale->required_deposit > 0 ? min($balance['due'], $balance['deposit_due']) : $balance['due'],
                default => $balance['due'],
            };
            abort_if((int) $data['amount'] > $limit, 422, 'The amount exceeds the applicable sale balance.');
            $currency = $sale->agreed_currency ?: config('autosphere.currency');
            $vehicle = Vehicle::findOrFail($sale->vehicle_id);
            $customer = User::findOrFail($sale->user_id);
            $net = $balance['receipts'] + ($refund ? -(int) $data['amount'] : (int) $data['amount']);
            $id = DB::table('sale_payments')->insertGetId([
                ...$data, 'sale_id' => $saleId, 'actor_id' => $actor->id, 'currency' => $currency,
                'reference' => 'SAL-'.Str::upper(Str::random(12)),
                'snapshot' => json_encode([
                    'business' => config('autosphere.name'), 'customer' => $customer->name,
                    'vehicle' => $vehicle->brand.' '.$vehicle->model,
                    'sale' => $sale->reference, 'agreed_price' => $sale->agreed_price,
                    'net' => $net, 'due' => max(0, $sale->agreed_price - $net),
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($actor, 'sale_payment.'.$data['type'], 'payment', $id, $sale->branch_id, ['sale_id' => $saleId]);
            CustomerUpdates::record($sale->user_id, $refund ? 'refund_issued' : 'sale_payment_received', [
                'section' => 'sale', 'id' => $saleId, 'reference' => $sale->reference,
            ]);
            return DB::table('sale_payments')->find($id);
        }, 3);
    }
}
