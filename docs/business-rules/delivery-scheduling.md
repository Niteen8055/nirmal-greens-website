# Delivery Scheduling Business Rules

## 1. Timezone and cutoff

All booking-day and booking-cutoff decisions use `Asia/Kolkata`.

The server records the booking timestamp. Do not trust a browser-submitted booking timestamp for deciding the schedule.

The stated cutoff is 12:00 PM. The exact treatment of a booking timestamp equal to 12:00:00 is **pending confirmation**. A proposed implementation convention is `before 12:00` versus `at_or_after 12:00`, but do not treat that convention as owner-approved until confirmed.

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

**Confirmed:** The monthly cycle has four deliveries.

**Recommended implementation:** Once the first delivery date is calculated, schedule the remaining three deliveries at seven-day intervals:

`delivery_2 = delivery_1 + 7 days`

`delivery_3 = delivery_2 + 7 days`

`delivery_4 = delivery_3 + 7 days`

Persist the four dates. Do not recalculate existing booked deliveries whenever an admin changes a scheduling rule.

## 4. Delivery windows

| Window code | Start time | End time |
|---|---|---|
| MORNING | 06:00 | 10:00 |
| EVENING | 17:00 | 21:00 |

**Confirmed:** The customer selects the delivery window.

**Pending clarification:** Whether the customer chooses one window for the entire four-delivery cycle or chooses separately for each delivery. The database supports either approach by assigning a `delivery_slot_id` to each delivery. The initial UI can offer one cycle-level preference and copy it to all four deliveries, while still allowing an authorised per-delivery change, if that matches the intended customer experience.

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

The reservation expiry duration should be configuration, not a hardcoded value. Choose it based on checkout UX and operational requirements.

## 6. Schedule algorithm

1. Receive the customer booking request.
2. Capture server time and convert it to `Asia/Kolkata`.
3. Get ISO weekday and local time.
4. Resolve the active rule by weekday and cutoff condition.
5. If no active rule exists, reject scheduling with a clear validation error; do not silently fall back.
6. Resolve the target weekday in the next ISO calendar week.
7. Generate three additional dates at +7-day intervals.
8. Offer/check eligible morning/evening slots for each date.
9. Reserve all four slots transactionally.
10. Persist all four delivery records and the selected slot IDs.

## 7. Required automated tests

Test at least:

- Every defined weekday and cutoff branch.
- A booking one second before noon, exactly at noon and one second after noon (once boundary policy is approved).
- Week/month/year boundaries.
- Friday-after-noon schedule rejection while unconfigured.
- Four delivery dates exactly seven days apart.
- A full slot and a slot with one space remaining.
- Two concurrent requests attempting to reserve the last slot.
- Failure/expiry of checkout releasing all four holds.
- Successful payment converting holds to scheduled deliveries exactly once.
- Timezone/DST assumptions (India currently uses a single standard offset; still use the named timezone).
