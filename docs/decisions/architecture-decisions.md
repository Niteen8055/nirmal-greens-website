# Architecture Decisions and Open Questions

This register distinguishes owner-confirmed choices from technical recommendations and unresolved business policy.

## ADR-001 — Single Git monorepo

**Status:** Recommended and accepted in discussion.

Keep the existing PHP storefront at the repository root. Add `admin/` for React and `backend/` for Laravel. Keep shared documentation under `docs/`. Each application owns its own dependency manifest and build.

## ADR-002 — React standalone admin

**Status:** Selected.

Use a standalone React + TypeScript SPA in `admin/`, consuming Laravel REST APIs. Do not use Filament as a second admin interface. React owns presentation; Laravel owns authentication, authorization and business rules.

## ADR-003 — Laravel modular monolith

**Status:** Recommended.

Use one Laravel 13 application grouped into Identity, Catalog, Subscription, Scheduling, Fulfilment, Billing and Notification domains. Do not introduce microservices for the initial release.

## ADR-004 — Payment method for 30-day cycles

**Status:** Pending confirmation.

The 30-day billing cycle is confirmed separately in ADR-011. The payment method for the current launch is not confirmed.

- AutoPay is not confirmed for the current launch.
- AutoPay may be considered in the future. It is not permanently excluded.
- Manual Razorpay Orders is a candidate implementation, not an approved business decision.
- Do not implement or present manual Razorpay Orders or AutoPay as approved until explicit business approval is recorded.

- **Current launch scope:** payment method pending business confirmation.
- **Possible future capability:** AutoPay may be evaluated later, subject to separate approval and design.

## ADR-005 — Plan quantity is per delivery

**Status:** Confirmed.

Nirmal Basics is 50 g per delivery, Nirmal Health 100 g per delivery and Nirmal Personalized 200 g per delivery. Each 30-day cycle includes four deliveries.

## ADR-006 — One selected variety per delivery

**Status:** Confirmed.

Customer selects four distinct varieties for a cycle. Selection order maps to delivery sequence: variety 1 to delivery 1, variety 2 to delivery 2, variety 3 to delivery 3 and variety 4 to delivery 4. Each delivery contains only its assigned microgreen. `delivery_items` is not part of the launch model.

## ADR-007 — Delivery window selected by customer

**Status:** Confirmed.

The available windows are 06:00–10:00 and 17:00–21:00 `Asia/Kolkata`. The customer selects one window per cycle. The same window applies to all four deliveries in that cycle. Persist the selected slot through each delivery's slot reservation, copied from the cycle-level selection.

## ADR-008 — First-delivery schedule

**Status:** Partially confirmed.

| Booking | First delivery |
|---|---|
| Monday before 12 PM | Following week Monday |
| Monday after 12 PM | Following week Wednesday |
| Tuesday any time | Following week Wednesday |
| Wednesday any time | Following week Friday |
| Thursday any time | Following week Friday |
| Friday before 12 PM | Following week Friday |
| Friday after 12 PM | **Not specified** |
| Saturday any time | Following week Saturday |
| Sunday any time | Following week Sunday |

**Open item:** Owner selected “other” for Friday after 12 PM, but did not provide the replacement weekday. Keep this schedule rule disabled until specified.

**Open boundary:** Exact booking time 12:00:00 has not been explicitly classified. The provisional implementation convention is to treat it as the after-cutoff branch. This needs owner confirmation.

## ADR-009 — Subsequent delivery interval

**Status:** Confirmed.

Schedule deliveries on delivery-relative Day 1, Day 8, Day 15 and Day 22 from the first confirmed delivery date. Persist calculated dates on delivery records so future rule changes do not rewrite existing commitments.

## ADR-010 — Full plan quantity per delivery

**Status:** Confirmed.

Plan weight is the full quantity for each delivery. Each delivery contains one assigned microgreen and receives the full plan quantity.

- Each cycle variety row stores the full plan quantity in `subscription_cycle_varieties.grams_per_delivery`.
- Each delivery stores the full plan quantity in `deliveries.quantity_grams`.
- For a 50 g plan, every cycle variety row and every delivery is 50 g.
- For a 100 g plan, every cycle variety row and every delivery is 100 g.
- For a 200 g plan, every cycle variety row and every delivery is 200 g.

The four cycle variety rows total `4 × plan grams per delivery`. Do not split the plan quantity across varieties.

## ADR-011 — Fixed 30-day billing cycle

**Status:** Confirmed. Option A.

Billing uses exactly 30 consecutive local calendar dates in `Asia/Kolkata`, not calendar months. The verified payment date is the billing reference. The booking or checkout date is not.

- `paid_at` stores the verified capture timestamp in UTC, not webhook arrival time.
- `period_start_on` is the successful payment date in `Asia/Kolkata`.
- `period_end_on` is `period_start_on` + 29 calendar days, inclusive.
- `next_cycle_due_on` is the latest successful payment date + 30 calendar days.
- Each successful renewal payment starts a fresh 30-day period from its own payment date.
- Each paid cycle keeps its full 30-day nominal range. Early renewal never shortens the previous cycle's `period_end_on`.

Do not use calendar-month addition or month-end clamping. A 31 January payment is not special.

**Implications:**

- **Option A:** successive cycles' nominal `period_start_on` to `period_end_on` ranges may overlap after early renewal.
- Nominal billing overlap is informational only. It creates no overlapping delivery entitlement and does not extend the previous cycle.
- The four-delivery gate is unchanged: the next cycle cannot start until all four previous-cycle deliveries are completed.
- Unused days are not carried forward, credited or added to the new cycle.
- Early renewal is permitted immediately after all four deliveries complete, even before Day 30.
- Four deliveries stay seven days apart from the first confirmed delivery date, independent of billing.
- A paid delivery that falls after Day 30 is still fulfilled and blocks renewal until completed.
- `period_end_on` is informational and must never expire an outstanding paid delivery.

## ADR-012 — Slot reservation during checkout

**Status:** Confirmed.

Reserve all four customer-selected date/window slots transactionally before redirecting to payment. The four slots are all-or-none. Create four persistent `delivery_slot_reservations` records with status `held`. The hold is exactly 15 minutes and starts when the four reservations are created. All four reservations share the same expiry timestamp.

Reservation lifecycle:

- **Successful payment within the hold:** confirm all four existing reservation records. Change status from `held` to `confirmed`. Keep all four slot capacities reserved. Activate and schedule the cycle exactly once.
- **Failed payment or expired hold:** release all four reserved slots. Mark each reservation `released` or `expired` as applicable. Decrement each slot's `reserved_count` exactly once. Never physically delete reservation records.
- **History:** preserve reservation records and their state transitions for auditing and troubleshooting.
- **Idempotency:** duplicate payment callbacks and duplicate expiry jobs must be safe and must not increment or decrement capacity twice.
- **Eligibility boundary:** the verified capture timestamp decides eligibility, not webhook arrival. Capture before `hold_expires_at` is on time. Capture at or after it is late.
- **On-time capture with expired rows:** hand off to `payment_received_pending_scheduling` only when the cycle is `payment_expired`. Do not confirm expired rows.
- **Late capture:** expire held rows and release capacity once. Already expired rows stay unchanged. Do not hand off or schedule replacements.
- **Cycle integrity:** `awaiting_payment` with four expired reservations is an integrity conflict. Already `payment_received_pending_scheduling` is an idempotent no-op.
- **Released:** failed-payment terminal state. No automatic recovery or capacity restoration.
- **Confirmed:** reservation idempotent only. Billing reconciles distinct payment references.
- **Atomicity:** reservation status, slot capacity and cycle status change together or not at all.
- **Lock order:** when both are locked, lock reservation rows first in ascending `delivery_slot_reservations.id`, then slot rows in ascending `delivery_slots.id`.

Late payment after hold expiry follows ADR-018. Admin replacement scheduling reuses the same four persistent reservation records.

## ADR-013 — Renewal eligibility

**Status:** Confirmed.

The customer may renew immediately after the fourth delivery of the current cycle is completed, even before Day 30 of the billing period. A pending checkout cycle may be created in `awaiting_payment`, but it becomes paid only after its own payment is verified by the backend.

Do not create a new cycle while any delivery from the preceding cycle remains incomplete. A delayed, already-paid delivery is still fulfilled after Day 30.

## ADR-014 — Customer-specific produce allocation

**Status:** Confirmed.

Every delivery must have its produce reserved against that customer delivery before harvesting. The customer's four selected varieties and their selection order are the source of truth. Delivery 1 receives variety 1, delivery 2 receives variety 2, delivery 3 receives variety 3 and delivery 4 receives variety 4.

Cultivation and sourcing management remain outside the backend scope. Do not add cultivation batch or sourcing tables to the launch model.

## ADR-015 — Fulfilment assignment locks

**Status:** Confirmed.

- Microgreen assignment is editable until the delivery is Packed.
- When `packed_at` is set, `assigned_microgreen_id` is locked.
- Delivery date and slot cannot change after Packed.
- Delivery-person assignment is editable until status becomes Out for Delivery.
- When status becomes `out_for_delivery`, `assigned_to_user_id` is locked.
- Later correction requires a separate authorised workflow.

## ADR-016 — Delivery OTP and failure reasons

**Status:** Confirmed.

- Successful delivery requires an email OTP.
- The OTP has no time expiry.
- The OTP remains valid until consumed or invalidated.
- Five incorrect attempts are allowed.
- Generating a new OTP invalidates the previous active OTP.
- Store only a hash of the OTP.
- Failed deliveries require a reason.
- Approved reasons: customer unavailable, customer refused, address not found, Other.

## ADR-017 — Append-only delivery audit

**Status:** Confirmed.

Delivery audit records are append-only. They must not be updated or deleted. Each audit record captures actor, event type, old values, new values and reason where applicable. If both delivery and reservation references are present, they must describe the same delivery/reservation pair.

Enforce with database triggers plus a runtime database account without `DROP` or `TRIGGER` privileges. MySQL `TRUNCATE` bypasses `DELETE` triggers, so runtime account must not hold `DROP`. Run migrations with a separate elevated database account.

## ADR-018 — Late payment after reservation expiry

**Status:** Confirmed.

Use the verified capture timestamp, not webhook arrival time.

If payment was captured before the original hold expiry but the expiry worker has already released the reservations:

1. Attempt to reserve all four original slots atomically.
2. Reuse the existing reservation records for delivery sequences 1–4.
3. Update their slot assignments and statuses transactionally.
4. If all four original slots are available, mark all four reservations `confirmed` and activate the cycle. Keep each slot's capacity reserved exactly once.
5. If even one original slot is unavailable, reserve none. Preserve the old reservation state and slot assignment in append-only audit history.
6. Set the cycle status to `payment_received_pending_scheduling`.
7. An admin schedules four replacement slots atomically using the same reservation records.
8. Preserve the original delivery window and seven-day spacing between replacement deliveries.
9. Never partially reserve replacement slots. Never delete reservation records.

## Decisions required before production

1. Which weekday should receive bookings made Friday after 12 PM?
2. Does exactly 12:00 PM follow the before-cutoff or after-cutoff rule?
3. Which payment method is approved for the current launch: manual per-cycle Razorpay Orders, AutoPay, or another option?
4. Is AutoPay deferred to a future phase or included in launch scope?
5. Are the listed plan prices inclusive of applicable taxes and delivery charges, or should those be represented separately?
6. May a customer hold multiple non-terminal subscriptions at the same time?
7. What are the cancellation and refund rules for an already-paid cycle?
8. How long are expired unpaid cycles and their payment attempts retained?

Do not silently choose answers to these questions in production code. ADRs marked Confirmed remain confirmed; ADR-004 remains pending confirmation.
