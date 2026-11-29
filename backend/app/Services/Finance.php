<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Finance
{
    public function balances(Booking $booking): array
    {
        $types = DB::table('payments')->where('booking_id', $booking->id)->groupBy('type')
            ->selectRaw('type, sum(amount) as amount')->pluck('amount', 'type');
        return [
            'paid' => (int) ($types['rental_payment'] ?? 0) - (int) ($types['rental_refund'] ?? 0),
            'held' => (int) ($types['deposit_collection'] ?? 0) - (int) ($types['deposit_release'] ?? 0),
        ];
    }

    public function record(User $actor, Booking $booking, array $data): object
    {
        return DB::transaction(function () use ($actor, $booking, $data) {
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);
            Access::branch($actor, $booking->branch_id);
            $adjustment = in_array($data['type'], ['rental_refund', 'deposit_release'], true);
            Access::roles($actor, $adjustment ? ['accountant'] : ['accountant', 'branch_manager', 'rental_agent']);
            $previous = DB::table('payments')->where('booking_id', $booking->id)->where('request_key', $data['request_key'])->first();
            if ($previous) {
                abort_unless($previous->type === $data['type'] && (int) $previous->amount === (int) $data['amount']
                    && $previous->method === $data['method'] && $previous->reason === ($data['reason'] ?? null), 409, 'This payment reference has different details.');
                return $previous;
            }

            $balances = $this->balances($booking);
            $invoice = DB::table('invoices')->where('booking_id', $booking->id)->value('snapshot');
            $total = $invoice ? json_decode($invoice, true, flags: JSON_THROW_ON_ERROR)['total'] : $booking->price_snapshot['total'];
            $active = in_array($booking->status, ['confirmed', 'ready_for_pickup', 'active_rental', 'overdue', 'returned', 'under_inspection', 'completed'], true);
            $limit = match ($data['type']) {
                'rental_payment' => $active ? $total - $balances['paid'] : 0,
                'rental_refund' => $balances['paid'],
                'deposit_collection' => in_array($booking->status, ['confirmed', 'ready_for_pickup'], true) ? $booking->price_snapshot['deposit'] - $balances['held'] : 0,
                'deposit_release' => in_array($booking->status, ['completed', 'cancelled', 'no_show'], true) ? $balances['held'] : 0,
            };
            abort_if($data['amount'] > $limit, 422, 'The amount exceeds the permitted balance for this operation.');
            $id = DB::table('payments')->insertGetId([
                ...$data, 'booking_id' => $booking->id, 'user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($actor, 'payment.'.$data['type'], 'payment', $id, $booking->branch_id, ['booking_id' => $booking->id]);
            return DB::table('payments')->find($id);
        }, 3);
    }
}
