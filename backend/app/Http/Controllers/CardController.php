<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\Access;
use App\Services\CardPayments;
use App\Services\Finance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class CardController extends Controller
{
    public function history(Request $request, Booking $booking, CardPayments $card, Finance $finance): array
    {
        $actor = $request->user();
        $staff = $request->is('api/v1/staff/*');
        if ($staff) {
            Access::roles($actor, ['branch_manager', 'rental_agent', 'accountant', 'support']);
            Access::booking($actor, $booking);
        } else {
            abort_unless($actor->id === $booking->user_id, 404);
        }
        $checkouts = DB::table('card_checkouts')->where('booking_id', $booking->id);
        $refunds = DB::table('card_refunds')->whereIn('card_checkout_id', (clone $checkouts)->select('id'));
        return [
            'mode' => $card->mode(),
            'payable' => in_array($booking->status, CardPayments::PAYABLE, true),
            'balance' => max(0, $finance->total($booking) - $finance->balances($booking)['paid']),
            'currency' => $booking->price_snapshot['currency'],
            'transactions' => DB::table('payments')->where('booking_id', $booking->id)->orderByDesc('id')->get(['id', 'type', 'amount', 'method', 'created_at']),
            'checkouts' => $checkouts->latest()->get(['id', 'status', 'amount', 'mode', 'expires_at']),
            'refunds' => $refunds->latest()->get(['id', 'card_checkout_id', 'status', 'amount']),
        ];
    }

    public function start(Request $request, Booking $booking, CardPayments $card): array
    {
        return $card->start($request->user(), $booking);
    }

    public function cancel(Request $request, Booking $booking, CardPayments $card): array
    {
        return $card->cancel($request->user(), $booking);
    }

    public function refund(Request $request, Booking $booking, string $checkout, CardPayments $card): array
    {
        return $card->refund($request->user(), $booking, $checkout, $request->validate([
            'request_key' => 'required|uuid', 'amount' => 'required|integer|min:1|max:1000000000', 'reason' => 'required|string|max:255',
        ]));
    }

    public function webhook(Request $request, CardPayments $card)
    {
        abort_unless($card->mode(), 404);
        $body = $request->getContent();
        abort_if(strlen($body) > 262144, 413);
        try {
            $event = Webhook::constructEvent($body, (string) $request->header('Stripe-Signature'), (string) config('card.webhook_secret'), 300);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            abort(400, 'Invalid payment signature.');
        }
        $card->webhook($event->toArray());
        return response()->noContent();
    }
}
