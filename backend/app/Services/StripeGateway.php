<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

final class StripeGateway implements CardGateway
{
    public function mode(): ?string
    {
        $mode = config('card.mode');
        $key = (string) config('card.secret');
        $webhook = (string) config('card.webhook_secret');
        if (!in_array($mode, ['sandbox', 'live'], true) || !str_starts_with($webhook, 'whsec_')) {
            return null;
        }
        $prefix = $mode === 'live' ? 'live' : 'test';
        $origin = parse_url((string) config('card.frontend_url'));
        $safeOrigin = isset($origin['host'], $origin['scheme']) && !isset($origin['user'], $origin['pass'])
            && ($origin['scheme'] === 'https' || ($mode === 'sandbox' && $origin['scheme'] === 'http'
                && in_array($origin['host'], ['localhost', '127.0.0.1'], true)))
            && empty($origin['query']) && empty($origin['fragment']);
        return $safeOrigin && preg_match('/^(sk|rk)_'.$prefix.'_/', $key) && ($mode !== 'live' || !config('autosphere.demo')) ? $mode : null;
    }

    public function createCheckout(object $checkout, string $bookingReference): array
    {
        $return = rtrim(config('card.frontend_url'), '/').'/account/bookings/'.$checkout->booking_id;
        $client = $this->client();
        return $this->request(fn () => $client->checkout->sessions->create([
            'mode' => 'payment', 'payment_method_types' => ['card'],
            'client_reference_id' => $checkout->id, 'metadata' => ['autosphere_checkout' => $checkout->id],
            'payment_intent_data' => ['metadata' => ['autosphere_checkout' => $checkout->id]],
            'success_url' => $return.'?card=processing', 'cancel_url' => $return.'?card=cancelled',
            'expires_at' => CarbonImmutable::parse($checkout->expires_at)->timestamp,
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => strtolower($checkout->currency), 'unit_amount' => $checkout->amount,
                'product_data' => ['name' => 'AutoSphere rental '.$bookingReference],
            ]]],
        ], ['idempotency_key' => 'autosphere-checkout-'.$checkout->id])->toArray());
    }

    public function createRefund(object $refund, object $checkout): array
    {
        $client = $this->client();
        return $this->request(fn () => $client->refunds->create([
            'payment_intent' => $checkout->payment_intent, 'amount' => $refund->amount,
            'metadata' => ['autosphere_refund' => $refund->id],
        ], ['idempotency_key' => 'autosphere-refund-'.$refund->id])->toArray());
    }

    public function closeCheckout(object $checkout): array
    {
        $client = $this->client();
        $session = $this->request(fn () => $client->checkout->sessions->retrieve($checkout->session_id)->toArray());
        if (($session['status'] ?? '') === 'open') {
            return $this->request(fn () => $client->checkout->sessions->expire($checkout->session_id, [],
                ['idempotency_key' => 'autosphere-expire-'.$checkout->id])->toArray());
        }
        return $session;
    }

    private function client(): StripeClient
    {
        abort_unless($this->mode(), 503, 'Online card payments are disabled.');
        return new StripeClient(['api_key' => config('card.secret'), 'max_network_retries' => 1]);
    }

    private function request(callable $request): array
    {
        try {
            return $request();
        } catch (ApiErrorException $error) {
            Log::warning('Card provider request failed', ['provider' => 'stripe', 'status' => $error->getHttpStatus(), 'code' => $error->getStripeCode()]);
            abort(503, 'Card processing is temporarily unavailable. Retry this payment from the reservation.');
        }
    }
}
