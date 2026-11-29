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

## ADR-004 — Manual monthly billing

**Status:** Confirmed.

Use Razorpay Orders and Checkout, one payment per monthly cycle. Customers initiate renewals manually. Do not create automatic recurring mandates/subscriptions for this requirement.

## ADR-005 — Plan quantity is per delivery

**Status:** Confirmed.

Nirmal Basics is 50 g per delivery, Nirmal Health 100 g per delivery and Nirmal Personalized 200 g per delivery. Each monthly cycle includes four deliveries.

## ADR-006 — Four varieties in every delivery

**Status:** Confirmed.

Customer selects four distinct varieties for a cycle; all four are included in each of its four deliveries.

## ADR-007 — Delivery window selected by customer

**Status:** Confirmed, selection scope pending.

The available windows are 06:00–10:00 and 17:00–21:00. Confirm whether one window is selected for the whole cycle or independently for each delivery. The database supports a slot per delivery.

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

**Open boundary:** Exact booking time 12:00:00 has not been explicitly classified. Proposed convention is to treat it as the after-cutoff branch, but this needs owner confirmation.

## ADR-009 — Subsequent delivery interval

**Status:** Recommended interpretation.

Schedule deliveries 2, 3 and 4 at seven-day intervals after the first delivery. Persist calculated dates on delivery records so future rule changes do not rewrite existing commitments.

## ADR-010 — Plan weight allocation across selected varieties

**Status:** Partially specified.

Plan weight is the total grams per delivery. The four selected varieties each receive a recorded `grams_per_delivery` allocation and the sum must equal the plan total.

**Open item:** Confirm whether allocation is equal by default or customer/admin-defined. Do not assume 12.5 g each for the 50 g plan until confirmed.

## ADR-011 — Monthly cycle boundaries

**Status:** Pending confirmation.

The cycle has four deliveries and manual monthly renewal. Define whether `period_start_on`/`period_end_on` are anchored to payment timestamp, first delivery date or another agreed billing period. Ensure cycles do not overlap and the next renewal is presented clearly to customers.

## ADR-012 — Slot reservation during checkout

**Status:** Recommended engineering safeguard.

Reserve all four customer-selected date/window slots transactionally before redirecting to payment. Create pending delivery placeholders with a configurable reservation expiry. On payment success, confirm the four deliveries; on failure/expiry, release all reservations.

## Decisions required before production

1. Which weekday should receive bookings made Friday after 12 PM?
2. Does exactly 12:00 PM follow the before-cutoff or after-cutoff rule?
3. Are plan grams split equally across the four varieties or allocated another way?
4. Is the delivery window selected once per monthly cycle or separately for every delivery?
5. What anchors the monthly cycle start/end and next renewal date?
6. What is the checkout slot-hold expiry duration?
7. Are the listed plan prices inclusive of applicable taxes and delivery charges, or should those be represented separately?

Do not silently choose answers to these questions in production code.
