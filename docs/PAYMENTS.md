# Stripe Checkout integration

AutoSphere uses Stripe-hosted Checkout for the outstanding rental charge after a reservation is confirmed. Staff record refundable vehicle deposits separately. The browser uses the hosted Stripe page, and AutoSphere stores provider references, audited payment entries, and verified refund states. A successful browser redirect displays a waiting state until settlement is recorded.

## Enable sandbox

Set these values in your untracked backend environment file using a Stripe sandbox account.

```dotenv
CARD_PAYMENT_MODE=sandbox
STRIPE_SECRET_KEY=
STRIPE_WEBHOOK_SECRET=
FRONTEND_URL=http://127.0.0.1:5173
```

Provide a sandbox secret key and the matching webhook signing secret. Keep them outside Git. Point the Stripe CLI or an HTTPS sandbox webhook endpoint at `/api/v1/webhooks/stripe`. Subscribe to these events.

- `checkout.session.completed`
- `checkout.session.expired`
- `refund.created`
- `refund.updated`
- `refund.failed`

Starter Stripe CLI invocation for the default local Laravel port.

```sh
stripe listen --events checkout.session.completed,checkout.session.expired,refund.created,refund.updated,refund.failed --forward-to http://127.0.0.1:8000/api/v1/webhooks/stripe
```

Use the signing secret printed by the listener on the development instance. Test a successful card payment, a declined card, a cancelled Checkout session, a duplicated event, and a partial refund from the staff booking page. Use Stripe’s published test cards. [Stripe testing](https://docs.stripe.com/testing)

## Settlement and reconciliation

A signed event must match the checkout attempt, payment mode, amount, currency, and provider identifiers before it changes the rental ledger. Event IDs and payment/refund references are unique. An open card checkout reserves the rental balance against competing cash entries, cancellations, or amendments. A signed expiration or a matching Stripe API response releases the checkout reservation. Customers can request expiry from payment history. Accountants and owners can request partial and full refunds against settled charges within their scope. Pending refunds appear in history before funds are marked returned.

Initiate refunds in AutoSphere to attach the provider refund to the rental and its audit history. Reconcile exceptional payments or refunds in the provider dashboard with AutoSphere’s operational ledger before closing the financial period. A pending Checkout whose create response was lost can be retried with the same idempotency reference. If retrieval fails after expiration, examine the provider records and logs before releasing the balance.

The automated verification uses a deterministic gateway fixture and the real Stripe SDK webhook signature parser. Hosted Stripe sandbox payment and refund execution requires your sandbox keys and webhook endpoint.

## Live operation

Set `CARD_PAYMENT_MODE=live` only after a successful sandbox run with your merchant account. Use production keys, a separate live signing secret, an HTTPS frontend URL, and a publicly reachable HTTPS webhook. Grant the API key permissions for Checkout sessions and refunds. Live mode is disabled in demo mode.

Stripe lists MAD as a presentment currency. Stripe’s merchant availability documentation determines whether your business can activate a payments account. Morocco is absent from the supported-merchant list checked for this implementation. A Morocco-only business needs an available acquirer and a provider adapter approved for its actual account and jurisdiction. [Stripe currencies](https://docs.stripe.com/currencies), [Merchant availability](https://stripe.com/global)
