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

## ADR-004 — Manual billing on 30-day cycles

**Status:** Confirmed.

Use Razorpay Orders and Checkout, one payment per 30-day cycle. Customers initiate renewals manually. Do not create automatic recurring mandates/subscriptions for this requirement.

## ADR-005 — Plan quantity is per delivery

**Status:** Confirmed.

Nirmal Basics is 50 g per delivery, Nirmal Health 100 g per delivery and Nirmal Personalized 200 g per delivery. Each 30-day cycle includes four deliveries.

## ADR-006 — Four varieties in every delivery

**Status:** Confirmed.

Customer selects four distinct varieties for a cycle; all four are included in each of its four deliveries.

## ADR-007 — Delivery window selected by customer

**Status:** Confirmed.

The available windows are 06:00–10:00 and 17:00–21:00 `Asia/Kolkata`. The customer selects one window per cycle. The same window applies to all four deliveries in that cycle. Persist the selected slot on each delivery record, copied from the cycle-level selection.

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

Schedule deliveries 2, 3 and 4 at seven-day intervals after the first delivery. Persist calculated dates on delivery records so future rule changes do not rewrite existing commitments.

## ADR-010 — Plan weight allocation across selected varieties

**Status:** Partially specified.

Plan weight is the total grams per delivery. The four selected varieties each receive a recorded `grams_per_delivery` allocation and the sum must equal the plan total.

**Provisional assumption (not owner-confirmed):** Allocate the total equally across the four varieties. For example, 100 g total means 25 g per variety. Keep the allocation strategy configurable and validate that the four allocations sum exactly to the plan total.

**Open item:** Confirm whether equal allocation remains the business rule or whether the customer/admin defines the split. Equal allocation is only the provisional initial implementation.

## ADR-011 — Fixed 30-day billing cycle

**Status:** Confirmed. Option A.

Billing uses exactly 30 consecutive local calendar dates in `Asia/Kolkata`, not calendar months. The verified payment date is the billing reference. The booking or checkout date is not.

- `paid_at` stores the verified payment timestamp in UTC.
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

**Status:** Recommended engineering safeguard.

Reserve all four customer-selected date/window slots transactionally before redirecting to payment. Create pending delivery placeholders with a configurable reservation expiry. On payment success, confirm the four deliveries; on failure/expiry, release all reservations.

## ADR-013 — Renewal eligibility

**Status:** Confirmed.

The customer may renew immediately after the fourth delivery of the current cycle is completed, even before Day 30 of the billing period. A pending checkout cycle may be created in `awaiting_payment`, but it becomes paid only after its own payment is verified by the backend.

Do not create a new cycle while any delivery from the preceding cycle remains incomplete. A delayed, already-paid delivery is still fulfilled after Day 30.

## Decisions required before production

1. Which weekday should receive bookings made Friday after 12 PM?
2. Does exactly 12:00 PM follow the before-cutoff or after-cutoff rule?
3. Are plan grams split equally across the four varieties or allocated another way?
4. What is the checkout slot-hold expiry duration?
5. Are the listed plan prices inclusive of applicable taxes and delivery charges, or should those be represented separately?
6. May a customer hold multiple non-terminal subscriptions at the same time?
7. What are the cancellation and refund rules for an already-paid cycle?
8. How long are expired unpaid cycles and their payment attempts retained?

Do not silently choose answers to these questions in production code.
