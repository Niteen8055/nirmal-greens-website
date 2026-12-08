# Delivery Scheduling Business Rules

## 1. Timezone and cutoff

All booking-day and booking-cutoff decisions use `Asia/Kolkata`.

The server records the booking timestamp. Do not trust a browser-submitted booking timestamp for deciding the schedule.

The stated cutoff is 12:00 PM. The exact treatment of a booking timestamp equal to 12:00:00 is **pending owner confirmation**. **Provisional implementation convention:** treat exactly 12:00 PM as the after-cutoff branch. Keep this labelled provisional until the client confirms it.

## 2. First-delivery rules

“Next week” is interpreted as the next ISO calendar week (Monday through Sunday), not simply seven days after the booking timestamp.

| Booking weekday | Booking time | First delivery weekday | Rule status |
|---|---|---|---|
| Monday | Before 12:00 | Following week Monday | Defined |
| Monday | After 12:00 | Following week Wednesday | Defined |
| Tuesday | Any time | Following week Wednesday | Defined |
| Wednesday | Any time | Following week Friday | Defined |
| Thursday | Any time | Following week Friday | Defined |
| Friday | Before 12:00 | Following week Friday | Defined |
| Friday | After 12:00 | Not specified | **Pending owner decision** |
| Saturday | Any time | Following week Saturday | Defined |
| Sunday | Any time | Following week Sunday | Defined |

Do not guess Friday-after-12 delivery day. Keep that schedule rule inactive/unconfigured until the business owner provides the intended weekday.

## 3. Subsequent deliveries

**Confirmed:** The subscription cycle has four deliveries on delivery-relative Day 1, Day 8, Day 15 and Day 22.

**Confirmed:** Once the first delivery date is calculated, schedule the remaining three deliveries at seven-day intervals:

`delivery_2 = delivery_1 + 7 days`

`delivery_3 = delivery_1 + 14 days`

`delivery_4 = delivery_1 + 21 days`

Persist the four calculated dates. Do not recalculate existing booked deliveries whenever an admin changes a scheduling rule.

Billing and delivery are independent timelines:

- The billing period lasts 30 local calendar days from the verified payment date.
- Delivery dates are calculated from the confirmed first delivery date, not from billing Day 1.
- The seven-day interval does not depend on the billing period or the calendar month.
- Delivery dates may extend beyond billing Day 30.
- Day 30 does not expire or cancel an outstanding paid delivery. Fulfil it, and block renewal until all four deliveries are complete.

## 4. Delivery windows

| Window code | Start time | End time |
|---|---|---|
| MORNING | 06:00 | 10:00 |
| EVENING | 17:00 | 21:00 |

**Confirmed:** The customer selects one delivery window per cycle. That selection applies to all four deliveries in the cycle.

Persist the selected slot through each delivery's slot reservation. When generating the four delivery records, copy the cycle-level window selection to each one through its reservation. Replacement scheduling must preserve the original delivery window.

## 5. Delivery capacity and slot reservations

Confirmed model:

- A `delivery_slot` represents one date and one delivery window.
- Each slot has a configured capacity and a `reserved_count`.
- Check and reserve all four selected delivery slots within one database transaction.
- Lock slot rows with `SELECT ... FOR UPDATE` / Laravel `lockForUpdate()` before checking capacity.
- Lock slots in ascending `delivery_slots.id` order.
- When a lifecycle operation locks both reservation rows and slot rows, lock reservations first in ascending `delivery_slot_reservations.id`, then slots.
- Create four persistent `delivery_slot_reservations` records with status `held` and `hold_expires_at` before redirecting to the approved payment flow.
- The checkout hold is exactly 15 minutes. It starts when the four reservations are created.
- All four reservations share the same expiry timestamp.
- A reservation must never exceed slot capacity.
- The four reservations are all-or-none. No partial reservation set is committed.

Reservation lifecycle:

- **Successful payment within the hold:** confirm all four existing reservation records. Change status from `held` to `confirmed`. Keep all four slot capacities reserved. Activate and schedule the cycle exactly once.
- **Failed payment or expired hold:** release all four reserved slots. Mark each reservation `released` or `expired` as applicable. Decrement each slot's `reserved_count` exactly once. Never physically delete reservation records.
- **History:** preserve reservation records and their state transitions for auditing and troubleshooting.
- **Idempotency:** duplicate payment callbacks and duplicate expiry jobs must be safe and must not increment or decrement capacity twice.
- **Late payment recovery:** reuse the existing reservation records for the corresponding delivery sequences. Update slot assignments and statuses transactionally.
- **Admin replacement scheduling:** reuse the same reservation records, preserve the original delivery window and preserve seven-day spacing between replacement deliveries.
- **Eligibility:** the verified capture timestamp decides eligibility, not webhook arrival.
- **On-time capture:** capture before `hold_expires_at` confirms held reservations. If the worker already expired them, hand off to `payment_received_pending_scheduling`.
- **Late capture:** capture at or after `hold_expires_at` expires held reservations and releases capacity once. Already expired reservations stay unchanged. No handoff and no replacement scheduling.
- **Cycle integrity:** `awaiting_payment` with four expired reservations is an integrity conflict. Handoff is valid only from `payment_expired`.
- **Released:** failed-payment terminal state. Do not restore capacity or recover automatically.
- **Confirmed:** reservation idempotent only. Financial reconciliation remains Billing-owned.

Late payment after hold expiry follows `payment-rules.md`. If the original slots are unavailable, reserve none and set the cycle to `payment_received_pending_scheduling` for admin replacement scheduling.

The 15-minute duration is configuration, not a hardcoded value.

### 5.1 Rescheduling constraints

- Admin may proactively reschedule any delivery that has not reached Packed.
- Replacement deliveries after late payment must preserve seven-day spacing.
- Individual delivery rescheduling must maintain at least one full calendar day between adjacent deliveries.
- A delivery that has reached Packed cannot be rescheduled through normal fulfilment operations.

## 6. Schedule algorithm

1. Receive the customer booking request.
2. Capture server time and convert it to `Asia/Kolkata`.
3. Get ISO weekday and local time.
4. Resolve the active rule by weekday and cutoff condition.
5. If no active rule exists, reject scheduling with a clear validation error; do not silently fall back.
6. Resolve the target weekday in the next ISO calendar week.
7. Generate three additional dates at +7-day intervals.
8. Offer/check the cycle's selected morning or evening window for each of the four dates.
9. Reserve all four slots transactionally.
10. Persist all four delivery records and their slot reservations, copied from the cycle-level window selection.

## 7. Required automated tests

Test at least:

- Every defined weekday and cutoff branch.
- A booking one second before noon, exactly at noon and one second after noon (once boundary policy is approved).
- Week/month/year boundaries.
- Friday-after-noon schedule rejection while unconfigured.
- Four delivery dates exactly seven days apart: delivery-relative Day 1, 8, 15 and 22.
- One cycle-level window selection copied to all four delivery reservations.
- New cycle rejected while any delivery from the preceding cycle is incomplete.
- A full slot and a slot with one space remaining.
- Two concurrent requests attempting to reserve the last slot.
- Failure/expiry of checkout releasing all four holds.
- All four holds sharing one 15-minute expiry starting at reservation.
- No partial reservation set committed.
- Capacity decremented once per released hold.
- Successful payment confirming the same four reservation records, not creating new ones.
- Failed payment marking reservations `released` or `expired` without deleting records.
- Duplicate payment callbacks and duplicate expiry jobs remaining idempotent.
- Late payment reusing the same four reservation records.
- Late payment re-reserving all four original slots or none.
- Late payment setting `payment_received_pending_scheduling` when capacity is unavailable.
- Late payment preserving the old reservation state and slot assignment in audit history.
- Admin replacement scheduling reusing the same four reservation records.
- Replacement scheduling preserving the original delivery window.
- Replacement deliveries preserving seven-day spacing.
- Individual rescheduling maintaining at least one full calendar day between adjacent deliveries.
- Admin proactively rescheduling any delivery that has not reached Packed.
- Packed delivery rescheduling rejection.
- Timezone/DST assumptions (India currently uses a single standard offset; still use the named timezone).
