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

**Confirmed:** The subscription cycle has four deliveries.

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

Persist the selected delivery slot on each individual delivery record. When generating the four delivery records, copy the cycle-level window selection to each one.

## 5. Delivery capacity and slot reservations

Recommended model:

- A `delivery_slot` represents one date and one delivery window.
- Each slot has a configured capacity and a `reserved_count`.
- Check and reserve all four selected delivery slots within one database transaction.
- Lock slot rows with `SELECT ... FOR UPDATE` / Laravel `lockForUpdate()` before checking capacity.
- Create four delivery placeholders in `pending_payment` state with a short-lived `reservation_expires_at` before redirecting to Razorpay. This holds capacity while the customer completes checkout.
- If payment succeeds, mark the cycle paid and the four deliveries `scheduled`.
- If checkout fails or the hold expires, cancel the pending delivery placeholders and release all four slot reservations.
- A reservation must never exceed slot capacity.

The reservation expiry duration should be configuration, not a hardcoded value. The exact duration is an **open decision**; do not invent one in this document.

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
10. Persist all four delivery records and the selected slot IDs, copied from the cycle-level window selection.

## 7. Required automated tests

Test at least:

- Every defined weekday and cutoff branch.
- A booking one second before noon, exactly at noon and one second after noon (once boundary policy is approved).
- Week/month/year boundaries.
- Friday-after-noon schedule rejection while unconfigured.
- Four delivery dates exactly seven days apart.
- One cycle-level window selection copied to all four delivery records.
- New cycle rejected while any delivery from the preceding cycle is incomplete.
- A full slot and a slot with one space remaining.
- Two concurrent requests attempting to reserve the last slot.
- Failure/expiry of checkout releasing all four holds.
- Successful payment converting holds to scheduled deliveries exactly once.
- Timezone/DST assumptions (India currently uses a single standard offset; still use the named timezone).
