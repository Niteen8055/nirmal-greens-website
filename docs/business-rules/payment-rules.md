# Payment Rules — Razorpay Manual 30-Day Billing

## 1. Billing model

**Confirmed:** Customers pay manually for each 30-day cycle.

Use Razorpay Orders and Checkout. Do not configure Razorpay Subscriptions, automatic recurring mandates or automatic deductions for this launch.

Each paid 30-day cycle has its own Razorpay Order and local payment transaction record. A customer must initiate the next cycle's payment.

A new verified payment creates a fresh 30-day period even when the previous cycle's nominal `period_end_on` is still in the future. The two nominal date ranges may overlap; the overlap is informational, and unused days are not credited to the new cycle.

## 2. Payment flow

1. Customer chooses a plan, four microgreens, address and one Morning or Evening delivery window for the cycle.
2. Laravel creates or reuses the appropriate subscription record.
3. Laravel creates a 30-day cycle in `awaiting_payment` state and snapshots plan price/quantity.
4. Laravel calculates four delivery dates and reserves four available slots transactionally.
5. Laravel creates a local `payment_transactions` row with a unique idempotency key.
6. Laravel creates a Razorpay Order using the cycle amount in paise and stores the provider order ID.
7. React/PHP frontend opens Razorpay Checkout with the returned public checkout data.
8. Frontend submits the checkout response to Laravel for server-side signature verification.
9. Razorpay webhook events are independently signature-verified and processed idempotently.
10. Only verified/captured payment success marks the transaction captured, the cycle paid and all four pending deliveries scheduled.
11. Payment failure or reservation expiry releases pending slot reservations and records the failed/expired outcome.

## 3. Backend verification

- Never trust a frontend `success` flag as proof of payment.
- Verify the Razorpay checkout signature on the backend using the secret key.
- Verify webhook signatures using the raw request body and configured webhook secret.
- Store provider order ID, payment ID, event ID and relevant status transitions.
- Use idempotency keys for order creation and unique webhook event IDs for event processing.
- A repeated webhook or verify request must not activate the cycle or create deliveries twice.
- Reconcile the expected amount/currency and the local cycle against the provider event before marking the cycle paid.
- Keep Razorpay API secret and webhook secret in backend environment variables only.

## 4. Payment transaction statuses

Suggested local statuses:

- `created` — local transaction/order creation started.
- `authorized` — provider indicates authorization, but the business activation rule must require captured/confirmed payment as applicable.
- `captured` — payment is confirmed and can activate the cycle.
- `failed` — payment attempt failed.
- `refunded` — a refund was completed.

If a customer retries payment, create a new payment attempt/order linked to the same cycle; do not overwrite the previous provider identifiers.

## 5. Webhook processing

For each webhook:

1. Read the raw request body.
2. Validate the signature before trusting the payload.
3. Insert the event under a unique `(provider, provider_event_id)` constraint.
4. Return a successful acknowledgement only after the event is safely persisted according to the chosen webhook handling design.
5. Dispatch processing through a queue where appropriate.
6. Process state transitions within a database transaction.
7. Record processing result, attempts and failure details.

Webhook delivery can be repeated. Duplicate events must be harmless.

## 6. Refunds and cancellations

Refund handling must create a separate refund record when refund support is implemented. Never delete or rewrite the original payment transaction. Define admin permissions, refund limits and status transitions before enabling refunds in production.

Cancelling a subscription prevents future cycles. It does not automatically erase or cancel a cycle already paid for; the business policy must define how already-paid deliveries are fulfilled or refunded.

## 7. Renewal workflow

- Calculate `next_cycle_due_on` as the latest successful payment date plus 30 local calendar days. The field is a reminder, not an entitlement expiry.
- Send a renewal reminder using the notification outbox.
- Customer opens the account/renewal flow and confirms the next cycle's plan and variety selections.
- Customer starts a new Razorpay Order and pays manually.
- Activate the next cycle only after verified payment.

Do not automatically charge a saved card or UPI mandate under the selected manual billing model.
