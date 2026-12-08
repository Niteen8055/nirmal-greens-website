# Fulfilment Business Rules

## 1. Scope

The backend owns customer-specific produce allocation, delivery records, delivery attempts, delivery confirmation OTPs, delivery audits and the fulfilment state transitions.

The client owns cultivation and sourcing operations. The backend does not manage cultivation batches, growing schedules, sourcing or harvest logistics in the launch model.

## 2. Customer-specific produce allocation

**Confirmed:** Every delivery must have its produce reserved against that customer delivery before harvesting.

- The customer selects four distinct microgreens for the cycle.
- Selection order is persisted as `subscription_cycle_varieties.sort_order` from 1 to 4.
- Delivery 1 is assigned variety 1.
- Delivery 2 is assigned variety 2.
- Delivery 3 is assigned variety 3.
- Delivery 4 is assigned variety 4.
- Each delivery contains only its assigned microgreen.
- Each delivery receives the full plan quantity: Basics 50 g, Health 100 g, Personalized 200 g.
- The assigned microgreen is customer-specific. There is no global, rotating or shared allocation.
- `deliveries.assigned_microgreen_id` must equal the customer's selected cycle variety for that delivery sequence.

Cultivation and sourcing remain outside the backend scope. Do not add cultivation batch or sourcing tables to the launch model.

## 3. Delivery schedule and window

- A cycle has exactly four deliveries.
- Delivery dates are delivery-relative: Day 1, Day 8, Day 15 and Day 22 from the first confirmed delivery date.
- Delivery 2 is 7 days after delivery 1.
- Delivery 3 is 14 days after delivery 1.
- Delivery 4 is 21 days after delivery 1.
- The customer selects one delivery window per cycle.
- The same window applies to all four deliveries.
- Persist the selected slot through the delivery's slot reservation.
- Do not recalculate existing booked delivery dates when an admin changes a scheduling rule.
- Admin may proactively reschedule any delivery that has not reached Packed.
- Replacement deliveries after late payment must preserve seven-day spacing.
- Individual delivery rescheduling must maintain at least one full calendar day between adjacent deliveries.

### 3.1 Reservation lifecycle

- Checkout creates four persistent `delivery_slot_reservations` rows with status `held`.
- The four reservations share one `hold_expires_at` exactly 15 minutes after creation.
- Successful payment within the hold changes all four rows from `held` to `confirmed`. Capacity stays reserved. The cycle activates exactly once.
- Failed payment or expired hold changes the rows to `released` or `expired` as applicable. Each slot's `reserved_count` is decremented exactly once.
- Reservation rows are never physically deleted. Their history remains available for audit and troubleshooting.
- Late payment recovery reuses the same four rows for delivery sequences 1–4 and updates slot assignments and statuses transactionally.
- Admin replacement scheduling reuses the same four rows and preserves the original delivery window and seven-day spacing.
- When both reservation and slot rows are locked, lock reservations first in ascending `delivery_slot_reservations.id`, then slots in ascending `delivery_slots.id`.
- Duplicate payment callbacks and duplicate expiry jobs must be idempotent.
- Old reservation state and slot assignment must be preserved in append-only audit history before recovery updates.
- The verified payment capture timestamp decides reservation eligibility. Webhook arrival time is ignored.
- Capture before `hold_expires_at`: held reservations become `confirmed`. If the expiry worker already expired them, hand off to `payment_received_pending_scheduling` without changing reservation status or capacity.
- Capture at or after `hold_expires_at`: held reservations become `expired` and capacity is released exactly once. Already expired reservations stay unchanged. No handoff and no replacement scheduling.
- A cycle in `awaiting_payment` with four expired reservations is an integrity conflict. Handoff is valid only from `payment_expired`; already `payment_received_pending_scheduling` is an idempotent no-op.
- Released reservations are a failed-payment terminal state. A later successful payment does not restore capacity or automatically recover the set.
- Confirmed reservations are idempotent at reservation level. Financial reconciliation of distinct payment references remains a Billing responsibility.
- Reservation status, slot capacity and cycle status change in one transaction, or not at all.

## 4. Assignment and change locks

### 4.1 Microgreen assignment

- Admin may change the assigned microgreen until the delivery is Packed.
- When `packed_at` is set, `assigned_microgreen_id` is locked.
- After Packed, no microgreen substitution is allowed without a separate authorised correction workflow.

### 4.2 Delivery date and slot

- Admin may proactively reschedule any delivery that has not reached Packed, subject to the scheduling constraints in section 3.
- When `packed_at` is set, the delivery date and slot are locked.
- This includes `delivery_slot_reservation_id` and the referenced slot date and window.
- After Packed, the delivery cannot be moved to another date or window through normal fulfilment operations.

### 4.3 Delivery-person assignment

- Admin may change `assigned_to_user_id` until the delivery status becomes Out for Delivery.
- When status becomes `out_for_delivery`, the delivery-person assignment is locked.
- After Out for Delivery, reassignment requires a separate authorised correction workflow.

### 4.4 Address changes

- Address changes apply to upcoming deliveries that are not Packed.
- Packed deliveries retain their existing address snapshot.
- A saved-address change must not rewrite the address snapshot of a Packed delivery.

## 5. Delivery OTP

- Successful delivery requires an email OTP.
- The email OTP is generated and sent when the admin changes the delivery status to `out_for_delivery`.
- The delivery person enters the OTP to confirm successful delivery.
- The OTP has no time expiry.
- The OTP remains valid until consumed or invalidated.
- The customer is allowed five incorrect attempts.
- After five incorrect attempts, the OTP is invalidated and verification is blocked until a new OTP is generated.
- Admin can generate a new OTP.
- Generating a new OTP invalidates the previous active OTP for that delivery attempt.
- Store only a hash of the OTP. Never store or log the raw code.

## 6. Delivery failure

A failed delivery requires a failure reason. The approved reasons are:

| Stored value | Display label |
|---|---|
| `customer_unavailable` | Customer unavailable |
| `customer_refused` | Customer refused |
| `address_not_found` | Address not found |
| `other` | Other |

Do not add another reason without business approval.

## 7. Audit history

- Delivery audit records are append-only.
- Audit records must not be updated or deleted.
- Every material delivery change records actor, event type, old values, new values and reason where applicable.
- The audit record must reference a delivery, a slot reservation, or both.
- If both references are present, they must describe the same delivery/reservation pair.
- Database triggers block update and delete. Runtime DB account must not hold `DROP` or `TRIGGER`; MySQL `TRUNCATE` bypasses `DELETE` triggers.
- Run migrations with a separate elevated database account.

## 8. Delivery statuses

The launch statuses are:

- `pending_scheduling`
- `scheduled`
- `packed`
- `out_for_delivery`
- `rescheduling_required`
- `delivered`

Delivery attempts use their own statuses: `out_for_delivery`, `failed`, `delivered`, `voided`.

## 9. Invariants

```text
delivery.assigned_microgreen_id = cycle_variety(sequence_number).microgreen_id
delivery.quantity_grams = cycle.grams_per_delivery
delivery.slot_reservation.delivery_slot_id is distinct per cycle
delivery.slot_reservation belongs to the cycle delivery window

one persistent reservation row per cycle delivery sequence
reservation rows are never physically deleted
successful payment confirms the same four reservation rows
failed payment or expiry marks reservations released or expired
capacity increments and decrements happen exactly once
late payment recovery and admin replacement reuse the same four reservation rows
old reservation state is preserved in append-only audit history

replacement_delivery_dates preserve exactly 7-day spacing
individual_reschedule keeps at least 1 full calendar day between adjacent deliveries
admin may proactively reschedule any delivery not yet Packed

if delivery.packed_at is not null:
    assigned_microgreen_id is immutable
    delivery_slot_reservation_id is immutable
    delivery date and window are immutable
    address_snapshot is immutable

if delivery.status in (out_for_delivery, delivered):
    assigned_to_user_id is immutable

delivery OTP is generated and sent when status becomes out_for_delivery
delivery person enters the OTP to confirm successful delivery
5 incorrect OTP attempts invalidate the OTP
admin may generate a new OTP
delivery_audits are append-only
```

## 10. Out of scope

- Cultivation batch tracking.
- Sowing and harvest scheduling.
- Sourcing and supplier management.
- Delivery-item rows for multiple varieties per delivery.
- OTP time expiry.
