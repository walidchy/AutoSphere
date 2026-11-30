<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CardPayments
{
    public const OPEN = ['starting', 'open'];

    public const PAYABLE = ['confirmed', 'ready_for_pickup', 'active_rental', 'overdue', 'returned', 'under_inspection', 'completed'];

    public function __construct(private CardGateway $gateway, private Finance $finance) {}

    public function mode(): ?string
    {
        return $this->gateway->mode();
    }

    public function start(User $actor, Booking $booking): array
    {
        abort_unless($actor->id === $booking->user_id, 404);
        $mode = $this->mode();
        abort_unless($mode, 503, 'Online card payments are disabled.');
        $checkout = DB::transaction(function () use ($booking, $mode) {
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);
            abort_unless(in_array($booking->status, self::PAYABLE, true), 409, 'This booking is not ready for online payment.');
            $open = DB::table('card_checkouts')->where('booking_id', $booking->id)->whereIn('status', self::OPEN)->first();
            if ($open) {
                abort_unless($open->mode === $mode, 409, 'An existing payment needs reconciliation.');
                return $open;
            }
            $remaining = $this->finance->total($booking) - $this->finance->balances($booking)['paid'];
            abort_if($remaining < 1, 409, 'There is no outstanding rental balance.');
            $id = Str::uuid()->toString();
            DB::table('card_checkouts')->insert([
                'id' => $id, 'booking_id' => $booking->id, 'status' => 'starting',
                'mode' => $mode, 'currency' => $booking->price_snapshot['currency'], 'amount' => $remaining,
                'expires_at' => now()->addMinutes(45), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return DB::table('card_checkouts')->find($id);
        }, 3);
        abort_if(now()->greaterThanOrEqualTo($checkout->expires_at), 409, 'This payment session is awaiting expiry confirmation.');
        if ($checkout->status === 'open') {
            return ['url' => $checkout->checkout_url];
        }
        $session = $this->gateway->createCheckout($checkout, $booking->reference);
        $url = $session['url'] ?? null;
        abort_unless(is_string($url) && parse_url($url, PHP_URL_SCHEME) === 'https'
            && parse_url($url, PHP_URL_HOST) === 'checkout.stripe.com'
            && $this->matchSession($checkout, $session), 502, 'The card provider returned an unexpected checkout.');
        $updated = DB::table('card_checkouts')->where('id', $checkout->id)->whereIn('status', self::OPEN)
            ->update(['session_id' => $session['id'], 'checkout_url' => $url, 'status' => 'open', 'updated_at' => now()]);
        abort_unless($updated, 409, 'The payment status has already changed. Refresh this reservation.');
        return ['url' => $url];
    }

    public function refund(User $actor, Booking $booking, string $id, array $data): array
    {
        Access::roles($actor, ['accountant']);
        Access::branch($actor, $booking->branch_id);
        $mode = $this->mode();
        abort_unless($mode, 503, 'Online card payments are disabled.');
        [$refund, $checkout] = DB::transaction(function () use ($actor, $booking, $id, $data, $mode) {
            Booking::lockForUpdate()->findOrFail($booking->id);
            $checkout = DB::table('card_checkouts')->where('booking_id', $booking->id)->find($id);
            abort_unless($checkout && $checkout->status === 'paid' && $checkout->mode === $mode, 404);
            $refunds = DB::table('card_refunds')->where('card_checkout_id', $id);
            $previous = (clone $refunds)->where('request_key', $data['request_key'])->first();
            if ($previous) {
                abort_unless((int) $previous->amount === (int) $data['amount'] && $previous->reason === $data['reason'],
                    409, 'This refund reference has different details.');
                return [$previous, $checkout];
            }
            $reserved = (clone $refunds)->whereIn('status', ['starting', 'pending', 'succeeded'])->sum('amount');
            abort_if($reserved + $data['amount'] > $checkout->amount, 422, 'The refund exceeds the available card balance.');
            $key = Str::uuid()->toString();
            DB::table('card_refunds')->insert([
                'id' => $key, 'card_checkout_id' => $id, 'actor_id' => $actor->id, 'request_key' => $data['request_key'],
                'amount' => $data['amount'], 'reason' => $data['reason'], 'status' => 'starting',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($actor, 'payment.card_refund_requested', 'booking', $booking->id, $booking->branch_id);
            return [$refunds->find($key), $checkout];
        }, 3);
        if ($refund->status !== 'starting') {
            return ['id' => $refund->id, 'status' => $refund->status];
        }
        $result = $this->gateway->createRefund($refund, $checkout);
        return $this->settleRefund($checkout, $refund->id, $result);
    }

    public function cancel(User $actor, Booking $booking): array
    {
        abort_unless($actor->id === $booking->user_id, 404);
        $mode = $this->mode();
        abort_unless($mode, 503, 'Online card payments are disabled.');
        $checkout = DB::table('card_checkouts')->where('booking_id', $booking->id)->whereIn('status', self::OPEN)->first();
        if (!$checkout) {
            return ['status' => 'closed'];
        }
        abort_unless($checkout->session_id && $checkout->mode === $mode, 409, 'Resume checkout to reconnect the pending provider session first.');
        $session = $this->gateway->closeCheckout($checkout);
        abort_unless($this->matchSession($checkout, $session), 409, 'Unexpected payment details.');
        $state = $session['status'] ?? '';
        abort_unless(in_array($state, ['expired', 'complete'], true), 409, 'The provider has not closed this checkout.');
        return DB::transaction(function () use ($checkout, $session, $state, $mode) {
            $this->settleCheckout($session, $state === 'expired' ? 'checkout.session.expired' : 'checkout.session.completed', $mode);
            return ['status' => DB::table('card_checkouts')->where('id', $checkout->id)->value('status')];
        }, 3);
    }

    public function webhook(array $event): void
    {
        $type = $event['type'] ?? '';
        $eventId = $event['id'] ?? '';
        $mode = $this->mode();
        abort_unless($mode && is_bool($event['livemode'] ?? null) && $event['livemode'] === ($mode === 'live'), 400, 'Unexpected payment mode.');
        abort_unless(is_string($eventId) && preg_match('/^evt_[a-zA-Z0-9_]{1,150}$/D', $eventId), 400, 'Invalid event.');
        $object = $event['data']['object'] ?? [];
        DB::transaction(function () use ($mode, $type, $eventId, $object) {
            $recorded = DB::table('card_webhook_receipts')->insertOrIgnore(['event_id' => $eventId, 'type' => $type, 'processed_at' => now()]);
            if (!$recorded) {
                return;
            }
            if (in_array($type, ['checkout.session.completed', 'checkout.session.expired'], true)) {
                $this->settleCheckout($object, $type, $mode);
            } elseif (in_array($type, ['refund.created', 'refund.updated', 'refund.failed'], true)) {
                $refundId = $object['metadata']['autosphere_refund'] ?? '';
                if (!Str::isUuid($refundId)) {
                    return;
                }
                $refund = DB::table('card_refunds')->find($refundId);
                $checkout = $refund ? DB::table('card_checkouts')->find($refund->card_checkout_id) : null;
                if ($checkout && $checkout->mode === $mode) {
                    $this->settleRefund($checkout, $refundId, $object);
                }
            }
        }, 3);
    }

    private function settleCheckout(array $session, string $type, string $mode): void
    {
        $id = $session['metadata']['autosphere_checkout'] ?? '';
        if (!Str::isUuid($id)) {
            return;
        }
        $reference = DB::table('card_checkouts')->find($id);
        if (!$reference || $reference->mode !== $mode) {
            return;
        }
        $booking = Booking::lockForUpdate()->findOrFail($reference->booking_id);
        $checkout = DB::table('card_checkouts')->lockForUpdate()->find($id);
        abort_unless($this->matchSession($checkout, $session), 409, 'Unexpected payment details.');
        if ($type === 'checkout.session.expired') {
            if (in_array($checkout->status, self::OPEN, true)) {
                DB::table('card_checkouts')->where('id', $id)->update(['status' => 'expired', 'checkout_url' => null, 'session_id' => $session['id'], 'updated_at' => now()]);
            }
            return;
        }
        $intent = $session['payment_intent'] ?? '';
        abort_unless(($session['payment_status'] ?? '') === 'paid' && is_string($intent)
            && preg_match('/^pi_[a-zA-Z0-9_]+$/D', $intent), 409, 'Payment settlement could not be verified.');
        if ($checkout->status === 'paid') {
            abort_unless($checkout->payment_intent === $intent, 409, 'The checkout is linked to a different payment.');
            return;
        }
        abort_unless(in_array($checkout->status, self::OPEN, true), 409, 'A closed checkout requires reconciliation.');
        DB::table('card_checkouts')->where('id', $id)->update([
            'status' => 'paid', 'session_id' => $session['id'], 'payment_intent' => $intent, 'checkout_url' => null, 'updated_at' => now(),
        ]);
        $this->ledger($booking, $booking->user_id, $id, 'rental_payment', $checkout->amount, $intent);
    }

    private function settleRefund(object $checkout, string $id, array $provider): array
    {
        return DB::transaction(function () use ($checkout, $id, $provider) {
            $booking = Booking::lockForUpdate()->findOrFail($checkout->booking_id);
            $refund = DB::table('card_refunds')->where('card_checkout_id', $checkout->id)->lockForUpdate()->find($id);
            $providerId = $provider['id'] ?? '';
            abort_unless($refund && is_string($providerId) && preg_match('/^re_[a-zA-Z0-9_]+$/D', $providerId)
                && $checkout->payment_intent === ($provider['payment_intent'] ?? '')
                && $checkout->currency === strtoupper($provider['currency'] ?? '')
                && (int) $refund->amount === ($provider['amount'] ?? null)
                && (!$refund->provider_id || $providerId === $refund->provider_id), 409, 'Unexpected refund details.');
            $status = match ($provider['status'] ?? '') {
                'succeeded' => 'succeeded', 'failed', 'canceled' => 'failed', default => 'pending',
            };
            abort_if($refund->status === 'failed' && $status === 'succeeded', 409, 'A closed refund requires reconciliation.');
            if ($refund->status === 'succeeded' || $refund->status === 'failed') {
                return ['id' => $id, 'status' => $refund->status];
            }
            DB::table('card_refunds')->where('id', $id)->update(['provider_id' => $providerId, 'status' => $status, 'updated_at' => now()]);
            if ($status === 'succeeded') {
                $this->ledger($booking, $refund->actor_id, $id, 'rental_refund', $refund->amount, $providerId, $refund->reason);
            }
            return ['id' => $id, 'status' => $status];
        }, 3);
    }

    private function matchSession(object $checkout, array $session): bool
    {
        $id = $session['id'] ?? '';
        return is_string($id) && preg_match('/^cs_[a-zA-Z0-9_]+$/D', $id)
            && (!$checkout->session_id || $checkout->session_id === $id)
            && ($session['metadata']['autosphere_checkout'] ?? null) === $checkout->id
            && ($session['client_reference_id'] ?? null) === $checkout->id
            && ($session['livemode'] ?? null) === ($checkout->mode === 'live')
            && strtoupper($session['currency'] ?? '') === $checkout->currency
            && ($session['amount_total'] ?? null) === (int) $checkout->amount;
    }

    private function ledger(Booking $booking, int $actor, string $key, string $type, int $amount, string $providerId, ?string $reason = null): void
    {
        $paymentId = DB::table('payments')->insertGetId([
            'booking_id' => $booking->id, 'user_id' => $actor, 'request_key' => $key, 'type' => $type, 'amount' => $amount,
            'method' => 'card', 'provider_reference' => $providerId, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('audit_events')->insert([
            'user_id' => $actor, 'action' => 'payment.'.$type, 'subject' => 'payment',
            'subject_id' => $paymentId, 'branch_id' => $booking->branch_id,
            'details' => json_encode(['method' => 'card', 'booking_id' => $booking->id], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
        CustomerUpdates::record($booking->user_id, $type === 'rental_payment' ? 'payment_received' : 'refund_issued', [
            'section' => 'booking', 'id' => $booking->id, 'reference' => $booking->reference,
        ]);
    }
}
