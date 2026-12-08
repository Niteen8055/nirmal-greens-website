# Payment Rules — Pending Payment Decision

## 1. Billing model

**Status:** Pending confirmation.

The payment method for the current launch is not confirmed. The 30-day billing cycle is confirmed separately.

- AutoPay is not confirmed for the current launch.
- AutoPay may be considered in the future. It is not permanently excluded.
- Manual Razorpay Orders is a candidate implementation, not an approved business decision.
- Do not implement or present manual Razorpay Orders or AutoPay as approved until explicit business approval is recorded.

The manual Razorpay flow described below is a candidate design only. It is not an approved payment flow.

If the candidate manual flow is approved, each paid 30-day cycle has its own Razorpay Order and local payment transaction record. The customer initiates the next cycle's payment.

A new verified payment creates a fresh 30-day period even when the previous cycle's nominal `period_end_on` is still in the future. The two nominal date ranges may overlap; the overlap is informational, and unused days are not credited to the new cycle.

The billing reference is the verified capture timestamp, not the webhook arrival time. Store the verified capture timestamp as `paid_at` in UTC, then derive `period_start_on` in `Asia/Kolkata`.

## 2. Candidate manual payment flow (not approved)

1. Customer chooses a plan, four microgreens, address and one Morning or Evening delivery window for the cycle.
2. Laravel creates or reuses the appropriate subscription record.
3. Laravel creates a 30-day cycle in `awaiting_payment` state and snapshots plan price/quantity.
4. Laravel calculates four delivery dates and reserves four available slots transactionally. The four slots are all-or-none. Create four persistent `delivery_slot_reservations` records with status `held`. The hold is 15 minutes and starts when the four reservations are created. All four share the same expiry.
5. Laravel creates a local `payment_transactions` row with a unique idempotency key.
6. Laravel creates a Razorpay Order using the cycle amount in paise and stores the provider order ID.
7. React/PHP frontend opens Razorpay Checkout with the returned public checkout data.
8. Frontend submits the checkout response to Laravel for server-side signature verification.
9. Razorpay webhook events are independently signature-verified and processed idempotently.
10. Only verified/captured payment success marks the transaction captured, the cycle paid and all four pending deliveries scheduled. Change status from `held` to `confirmed` on all four existing reservation records. Keep all four slot capacities reserved. Activate the cycle exactly once.
11. Payment failure or reservation expiry releases all four reserved slots. Mark each reservation `released` or `expired` as applicable. Decrement each slot's `reserved_count` exactly once. Never physically delete reservation records.

## 3. Backend verification

- Never trust a frontend `success` flag as proof of payment.
- Verify the Razorpay checkout signature on the backend using the secret key.
- Verify webhook signatures using the raw request body and configured webhook secret.
- Store provider order ID, payment ID, event ID and relevant status transitions.
- Use idempotency keys for order creation and unique webhook event IDs for event processing.
- A repeated webhook or verify request must not activate the cycle or create deliveries twice.
- Reconcile the expected amount/currency and the local cycle against the provider event before marking the cycle paid.
- Use the verified capture timestamp as the billing reference. Do not use webhook arrival time.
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

## 6. Late payment after reservation expiry

Scenario: the customer reserves four slots, starts Razorpay checkout, the hold expires and releases the slots, then Razorpay reports a successful payment captured before the hold expiry.

The verified capture timestamp decides whether the payment is valid. Do not use webhook arrival time.

- Capture before `hold_expires_at`: the payment is on time. Confirm held reservations. If the expiry worker already expired them, hand off to `payment_received_pending_scheduling`.
- Capture at or after `hold_expires_at`: the payment is late. Expire held reservations and release capacity once. Already expired reservations stay unchanged. Do not hand off and do not start replacement scheduling.
- Reservations in `released` state are failed-payment terminal. Do not recover them automatically.
- A cycle in `awaiting_payment` with four expired reservations is an integrity conflict.

Required recovery flow:

1. Attempt to reserve all four original slots atomically.
2. Reuse the existing reservation records for delivery sequences 1–4.
3. Update their slot assignments and statuses transactionally.
4. If all four original slots are available, mark all four reservations `confirmed` and activate the cycle. Keep each slot's capacity reserved exactly once.
5. If even one original slot is unavailable, reserve none. Preserve the old reservation state and slot assignment in append-only audit history.
6. Set the cycle status to `payment_received_pending_scheduling`.
7. An admin schedules four replacement slots atomically using the same reservation records.
8. Preserve the original delivery window and seven-day spacing between replacement deliveries.
9. Never partially reserve replacement slots. Never delete reservation records.

Duplicate payment callbacks and duplicate expiry jobs must be idempotent. Do not activate deliveries against expired reservations. Do not physically delete reservation records.

## 7. Refunds and cancellations

Refund handling must create a separate refund record when refund support is implemented. Never delete or rewrite the original payment transaction. Define admin permissions, refund limits and status transitions before enabling refunds in production.

Cancelling a subscription prevents future cycles. It does not automatically erase or cancel a cycle already paid for; the business policy must define how already-paid deliveries are fulfilled or refunded.

## 8. Candidate manual renewal workflow (not approved)

If the candidate manual flow is approved:

- Calculate `next_cycle_due_on` as the latest successful payment date plus 30 local calendar days. The field is a reminder, not an entitlement expiry.
- Send a renewal reminder using the notification outbox.
- Customer opens the account/renewal flow and confirms the next cycle's plan and variety selections.
- Customer starts a new Razorpay Order and pays manually.
- Activate the next cycle only after verified payment.

AutoPay is not confirmed for the current launch. If AutoPay is considered later, it requires separate business approval, provider design, mandate handling and customer consent.
