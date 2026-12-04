# Database Architecture

## 1. Database principles

- Database engine: MySQL 8.4 LTS, InnoDB, `utf8mb4`.
- Store money as integer paise (`BIGINT UNSIGNED`), never floating-point currency.
- Store weights as `DECIMAL(8,2)` grams.
- Store timestamps in UTC; interpret booking cutoffs and delivery windows in `Asia/Kolkata`.
- Use foreign keys and unique indexes to protect relationships and idempotency.
- Do not allow the PHP storefront or React admin to connect directly to MySQL. Laravel owns all business reads and writes.
- Preserve purchase-time snapshots for plan name, price, quantity and address.

## 2. Core domains and tables

The initial model contains 18 core tables. Laravel framework tables, RBAC package tables and optional operational tables may be added separately.

### Identity

#### `users`

Common identity for customers, administrators and delivery staff.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED | Primary key |
| `name` | VARCHAR(150) | Required |
| `email` | VARCHAR(191) | Required; unique |
| `phone` | VARCHAR(20) | Optional contact; normalised international format; unique when present |
| `password` | VARCHAR(255) | Nullable for OTP-only accounts |
| `email_verified_at` | TIMESTAMP nullable | Email verification |
| `phone_verified_at` | TIMESTAMP nullable | Phone verification |
| `status` | VARCHAR(30) | active, inactive, blocked |
| `created_at`, `updated_at` | TIMESTAMP | Laravel timestamps |

#### `customer_addresses`

Belongs to `users`. Include `label`, `contact_name`, `contact_phone`, `address_line_1`, `address_line_2`, `landmark`, `area`, `city`, `state`, `postal_code`, `country_code`, nullable latitude/longitude and `is_default`. Index `user_id`. A delivery copies a JSON address snapshot so past deliveries are not rewritten when a saved address changes.

#### `otp_challenges`

Stores the account/phone/email identifier, channel, hashed OTP, expiry timestamp, attempts, verified/consumed timestamp and creation metadata. Never store or log a raw OTP. Apply rate limits and attempt limits.

### Catalog

#### `microgreens`

Columns: `id`, `name`, unique `slug`, nullable `description`, `is_available`, `sort_order`, timestamps. Initial profile portfolio: Broccoli, Pink Radish, Mustard, Fenugreek, Sunflower and Spinach. Availability must be administratively configurable.

#### `subscription_plans`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED | Primary key |
| `code` | VARCHAR(50) | Unique: BASICS, HEALTH, PERSONALIZED |
| `name` | VARCHAR(120) | Display name |
| `price_minor` | BIGINT UNSIGNED | INR paise |
| `currency` | CHAR(3) | INR |
| `grams_per_delivery` | DECIMAL(8,2) | Plan quantity per delivery |
| `deliveries_per_cycle` | TINYINT UNSIGNED | 4 |
| `varieties_per_delivery` | TINYINT UNSIGNED | 4 |
| `is_active` | BOOLEAN | Availability |
| `sort_order` | SMALLINT | Display order |
| timestamps | | |

Subscription billing duration is a fixed 30-day business rule. Plans do not store a billing interval.

Initial seed values:

| Code | Plan | Price (INR) | `price_minor` | Grams per delivery |
|---|---|---:|---:|---:|
| BASICS | Nirmal Basics | 1,499 | 149900 | 50 |
| HEALTH | Nirmal Health | 2,499 | 249900 | 100 |
| PERSONALIZED | Nirmal Personalized | 3,499 | 349900 | 200 |

Amounts are treated as 30-day cycle prices for this design. Confirm the commercial price/cadence before going live.

### Subscription

#### `subscriptions`

Represents the ongoing customer relationship.

| Column | Type | Null | Notes |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED | no | Primary key |
| `user_id` | BIGINT UNSIGNED | no | FK `users.id` |
| `subscription_plan_id` | BIGINT UNSIGNED | yes | Latest successfully purchased plan |
| `status` | VARCHAR(30) | no | pending, active, payment_due, paused, cancelled, expired |
| `billing_mode` | VARCHAR(20) | no | `manual` |
| `started_at` | TIMESTAMP | yes | Set on first verified payment |
| `next_cycle_due_on` | DATE | yes | Latest payment date + 30 days |
| `cancelled_at` | TIMESTAMP | yes | |
| `created_at`, `updated_at` | TIMESTAMP | yes | Laravel timestamps |

`subscription_plan_id`, `started_at` and `next_cycle_due_on` stay NULL until the first payment is verified. The plan chosen for a pending checkout lives on `subscription_cycles.subscription_plan_id`. Do not replace the subscription's latest purchased plan until the new cycle's payment is verified.

`next_cycle_due_on` is the latest successful payment date plus 30 local calendar days in `Asia/Kolkata`. It is a reminder and reporting field only. It does not determine renewal eligibility and does not expire deliveries.

Indexes on `user_id`, `status` and `next_cycle_due_on`. No unique constraint on `user_id`; multiple non-terminal subscriptions per customer remain unresolved.

#### `subscription_cycles`

One entitlement/billing period under a subscription. Columns:

- `id`, `subscription_id` (FK, not null), `subscription_plan_id` (FK, not null; plan purchased for this cycle)
- `delivery_window_id` (BIGINT UNSIGNED, not null; FK `delivery_windows.id`)
- `checkout_idempotency_key` (VARCHAR(64), nullable, globally unique)
- `checkout_request_hash` (CHAR(64), nullable; SHA-256 hex of the canonical checkout payload)
- `cycle_number` (INT UNSIGNED, not null)
- `plan_name_snapshot` (not null)
- `amount_minor`, `currency` (not null)
- `grams_per_delivery`, `deliveries_per_cycle`, `varieties_per_delivery` (not null)
- `cycle_duration_days` (TINYINT UNSIGNED, not null, default `30`)
- `booking_at` (TIMESTAMP, not null; UTC booking timestamp)
- `paid_at` (TIMESTAMP, nullable while `awaiting_payment`; verified UTC payment timestamp)
- `period_start_on`, `period_end_on` (DATE, nullable while `awaiting_payment`; local dates)
- `status`, timestamps

`delivery_window_id` stores the customer's one selected window for the whole cycle. It is set before checkout. All four delivery slots must use this window. Do not allow a window change after the cycle's delivery reservations are established; application validation must reject any mismatch. Migration order must create `delivery_windows` before `subscription_cycles`.

The application must write `cycle_duration_days = 30` for every new cycle. Do not change this snapshot after cycle creation. Historical duration stays explicit even if the billing policy changes later.

After verified backend payment:

- `paid_at` = verified UTC payment timestamp.
- `period_start_on` = successful payment date in `Asia/Kolkata`.
- `period_end_on` = `period_start_on` + 29 days, inclusive.
- `cycle_duration_days` remains `30`.

`period_end_on` is informational. It must not expire an outstanding paid delivery or determine cycle completion. A renewal payment starts a fresh 30-day period from its own payment date; no calendar-month addition or month-end clamping.

Successive paid cycles may have overlapping nominal `period_start_on` to `period_end_on` ranges after early renewal. Each cycle keeps its full 30-day snapshot. The overlap is informational and creates no extra delivery entitlement. Do not add an exclusion constraint that prevents overlapping cycle date ranges.

`subscription_cycles.subscription_plan_id` is the actual plan purchased for that cycle and stays historical. Changing plan on renewal creates a new cycle reference; do not rewrite older cycles.

### Checkout idempotency

The checkout idempotency key is persisted on the pending cycle row, not in a separate table. The pending cycle is already the durable record a retry must find; a second table adds a write and a join without removing the race.

- `checkout_idempotency_key` is globally unique across `subscription_cycles`. Nullable unique indexes permit multiple NULLs for cycles not created through checkout.
- `checkout_request_hash` stores SHA-256 of the canonical checkout payload. Inputs: authenticated user id, selected plan id, the four selected microgreen ids in selection order, delivery window id and selected customer address id. Exclude server-generated timestamps, reservation expiry, provider order/payment ids and other transient provider values.
- `checkout_idempotency_key` and `checkout_request_hash` are both NULL or both populated. Enforce with a CHECK constraint on MySQL 8.4: `(checkout_idempotency_key IS NULL AND checkout_request_hash IS NULL) OR (checkout_idempotency_key IS NOT NULL AND checkout_request_hash IS NOT NULL)`.
- A repeated request looks up the cycle by key **and** by the authenticated user through `subscription_cycles.subscription_id → subscriptions.user_id`. Never return a cycle found only by key.
- Same key and same hash while the cycle is `awaiting_payment`: return the original pending cycle and its checkout state. Do not create another cycle, reservation set or payment attempt.
- Same key and different hash: reject with HTTP 409. Do not mutate the original cycle.
- A `payment_expired` cycle is never reactivated by replaying its old checkout key. A new deliberate checkout after expiry uses a new checkout key and creates a new cycle.
- Payment retries on an `awaiting_payment` cycle reuse the checkout key but create separate payment attempts with their own payment transaction idempotency keys.
- The same key from a different customer must not reveal the original cycle. Reject without exposing cycle, subscription or customer data.
- On a global unique-key violation at insert: roll back the attempted transaction, re-query the key scoped to the authenticated user, then apply the rules above. Same hash returns the existing checkout; different hash returns HTTP 409; another owner returns a generic HTTP 409 without identifying the owner.
- Checkout keys stay reserved for the lifetime of retained cycle records. Do not delete payment or cycle history to release a key. Retention of `payment_expired` cycles remains open; purging such a cycle releases its key under that policy.
- Do not delete an `awaiting_payment` cycle while its key may be retried.

This key is separate from `payment_transactions.idempotency_key`. The checkout key protects one pending cycle creation. The payment key protects one payment attempt against that cycle. A retry may reuse the checkout key while creating a new payment attempt with its own payment idempotency key.

Unique index `(subscription_id, cycle_number)`. Suggested statuses: awaiting_payment, paid, scheduled, active, completed, cancelled, payment_expired. The plan/price/quantity snapshots preserve what was purchased even if the catalogue changes later.

#### `subscription_cycle_varieties`

Stores the four distinct varieties chosen for a cycle. Columns: `id`, `subscription_cycle_id`, `microgreen_id`, `sort_order` (1–4), `grams_per_delivery`, timestamps.

Unique indexes:

- `(subscription_cycle_id, microgreen_id)` — no duplicate selected variety.
- `(subscription_cycle_id, sort_order)` — no duplicate selection position.

The sum of per-variety grams must equal the cycle's `grams_per_delivery`. This is validated by the application service in a database transaction. **Provisional:** the initial implementation splits total grams equally across the four varieties; keep the strategy configurable. Equal versus custom allocation is still open.

### Scheduling

#### `delivery_schedule_rules`

Columns: `id`, `booking_weekday` (ISO: Monday=1 ... Sunday=7), nullable `cutoff_time`, `cutoff_condition` (any, before, at_or_after), `target_week_offset`, nullable `target_weekday`, `is_active`, timestamps. Multiple rules are expected for Monday and Friday because they have cutoff branches. Keep Friday-after-noon inactive until its target weekday is confirmed.

#### `delivery_windows`

Seed two windows:

| Code | Start | End |
|---|---|---|
| MORNING | 06:00:00 | 10:00:00 |
| EVENING | 17:00:00 | 21:00:00 |

Columns: `id`, unique `code`, `name`, `start_time`, `end_time`, `is_active`, timestamps.

#### `delivery_slots`

One capacity record per date/window. Columns: `id`, `delivery_date`, `delivery_window_id`, `capacity`, `reserved_count`, timestamps. Availability is derived from `capacity` and `reserved_count`; no redundant open/full status is stored. Unique index `(delivery_date, delivery_window_id)`. CHECK constraints require `capacity > 0`, `reserved_count >= 0` and `reserved_count <= capacity`. Future reservation operations must use a database transaction, `lockForUpdate()`, capacity verification and an atomic `reserved_count` update. CHECK constraints reject invalid rows; they do not replace row locking. `reserved_count` includes payment-pending holds and confirmed scheduled deliveries; release it when a hold expires or a delivery is cancelled before fulfilment.

### Fulfilment

#### `deliveries`

Exactly four delivery records per 30-day cycle. Columns:

- `id`, `subscription_cycle_id`, `sequence_number` (1–4)
- `delivery_slot_id` (not null), nullable `customer_address_id`
- `address_snapshot` JSON
- nullable `assigned_to_user_id`
- `status`, `reservation_expires_at`
- `arrived_at`, `harvested_at`, `delivered_at`
- nullable `delivery_notes`, timestamps

Unique index `(subscription_cycle_id, sequence_number)`. `delivery_slot_id` references the individual date/window slot in `delivery_slots`; the cycle-level window preference lives on `subscription_cycles.delivery_window_id`. Include `pending_payment` as a status for the short reservation-hold period; after payment success, move to `scheduled`. Suggested lifecycle: pending_payment, scheduled, preparing, out_for_delivery, arrived, harvested, delivered, failed, cancelled. Delivery dates are independent of the 30-day billing period: delivery 2, 3 and 4 are the first confirmed date plus 7, 14 and 21 days. Keep delivery dates/slots persisted; do not silently recalculate existing orders after a rule change.

#### `cultivation_batches`

Columns: `id`, `microgreen_id`, unique `batch_code`, `sowing_date`, nullable `expected_harvest_date`, `status`, nullable `notes`, timestamps. Suggested statuses: growing, ready, harvested, discarded.

#### `delivery_items`

One row per selected variety for each delivery (four rows per delivery). Columns: `id`, `delivery_id`, `subscription_cycle_variety_id`, nullable `cultivation_batch_id`, `planned_grams`, nullable `actual_grams`, nullable `harvested_at`, notes, timestamps.

Unique index `(delivery_id, subscription_cycle_variety_id)`. This captures planned versus actual doorstep-harvested quantities and links each item to its cultivation batch where available.

### Billing

#### `payment_transactions`

Columns: `id`, `user_id`, `subscription_id`, `subscription_cycle_id`, `provider` (razorpay), nullable `provider_order_id`, nullable `provider_payment_id`, unique `idempotency_key`, `amount_minor`, `currency`, `status`, nullable `paid_at`, nullable failure code/description, nullable JSON metadata, timestamps.

`provider_order_id` must be nullable. The local payment transaction row is created before the Razorpay Order API call, so no provider order ID exists yet. `provider_payment_id` stays nullable until the provider supplies a payment ID. Nullable unique indexes are safe because MySQL permits multiple NULL values; many local attempts can exist before external identifiers are known.

Unique indexes on `(provider, provider_order_id)`, nullable `(provider, provider_payment_id)` and `idempotency_key`. A cycle may have multiple payment attempts, but only one successful payment should activate that cycle.

#### `payment_webhook_events`

Columns: `id`, `provider`, `provider_event_id`, `event_type`, payload JSON, signature-valid flag, processing status, `processed_at`, attempts, last error, timestamps. Unique index `(provider, provider_event_id)`. Store only the required webhook payload and protect/redact sensitive data.

### Notification

#### `notification_preferences`

One row per user. Columns: `id`, `user_id` (unique), `email_enabled`, `whatsapp_enabled`, `whatsapp_opt_in_at`, `whatsapp_opt_out_at`, timestamps. A valid WhatsApp opt-in is required before sending messages where applicable.

#### `notification_outbox`

Columns: `id`, nullable `user_id`, `recipient_address`, `channel`, `event_type`, `template_key`, `related_type`, `related_id`, JSON `payload`, unique `deduplication_key`, `status`, `attempts`, nullable `provider_message_id`, `scheduled_at`, `sent_at`, `last_error`, timestamps. Process asynchronously with Laravel queues.

## 3. RBAC and Laravel framework tables

Add Spatie Laravel Permission tables for roles, permissions and model assignments. Add Sanctum's `personal_access_tokens` only if bearer-token clients are needed; cookie-based first-party SPA authentication does not require issuing personal access tokens. Include Laravel queue/cache/session tables only if using the corresponding database drivers; the selected queue/cache approach is Redis.

## 4. Relationships, deletion policy and transaction boundaries

### 4.1 Foreign keys and delete behaviour

| Relationship | Delete behaviour |
|---|---|
| `customer_addresses` → `users` | RESTRICT |
| `subscriptions` → `users` | RESTRICT |
| `subscriptions` → `subscription_plans` | RESTRICT |
| `subscription_cycles` → `subscriptions` | RESTRICT |
| `subscription_cycles` → `subscription_plans` | RESTRICT |
| `subscription_cycles` → `delivery_windows` | RESTRICT |
| `delivery_slots` → `delivery_windows` | RESTRICT |
| `subscription_cycle_varieties` → `subscription_cycles` | RESTRICT |
| `subscription_cycle_varieties` → `microgreens` | RESTRICT |
| `cultivation_batches` → `microgreens` | RESTRICT |
| `deliveries` → `subscription_cycles` | RESTRICT |
| `deliveries` → `delivery_slots` | RESTRICT |
| `deliveries` → `customer_addresses` | SET NULL; preserve `address_snapshot` |
| `deliveries` → assigned users | SET NULL |
| `delivery_items` → `deliveries` | RESTRICT |
| `delivery_items` → `subscription_cycle_varieties` | RESTRICT |
| `delivery_items` → `cultivation_batches` | SET NULL |
| `payment_transactions` → `users` | RESTRICT |
| `payment_transactions` → `subscriptions` | RESTRICT |
| `payment_transactions` → `subscription_cycles` | RESTRICT |
| `notification_preferences` → `users` | RESTRICT |
| `notification_outbox` → `users` | SET NULL; `user_id` nullable |

Financial and fulfilment history must not disappear through cascading deletes. Use RESTRICT for references to paid cycles, payments, subscriptions and plan history. `SET NULL` is allowed only where the record keeps its own snapshot or loses only an optional pointer: `deliveries.customer_address_id` keeps `address_snapshot`, deliveries keep an optional assignee, and delivery items keep planned quantities. Every SET NULL target column must be nullable: `deliveries.customer_address_id`, `deliveries.assigned_to_user_id`, `delivery_items.cultivation_batch_id` and `notification_outbox.user_id`.

Plans, microgreens and delivery windows are deactivated rather than deleted when historical records reference them.

### 4.2 Constraints and application-level invariants

Database-enforced:

- Unique `(subscription_id, cycle_number)`.
- Unique nullable `checkout_idempotency_key` on `subscription_cycles`.
- CHECK that `checkout_idempotency_key` and `checkout_request_hash` are both NULL or both populated.
- Unique `(subscription_cycle_id, microgreen_id)` and `(subscription_cycle_id, sort_order)`.
- Unique `(subscription_cycle_id, sequence_number)` on deliveries.
- Unique `(delivery_id, subscription_cycle_variety_id)` on delivery items.
- Unique `(delivery_date, delivery_window_id)` on delivery slots.
- Unique provider order ID, unique provider payment ID, unique idempotency key, unique webhook event ID.
- Foreign keys with the delete behaviour in 4.1.

Enforced only by application logic inside a transaction:

- Exactly four cycle varieties and exactly four deliveries per paid cycle.
- Variety grams sum equals the cycle's `grams_per_delivery`.
- All four delivery slots belong to the cycle's `delivery_window_id`.
- Slot capacity check with row locks and atomic reservation.
- One successful payment activation per cycle.
- The window cannot change after reservations exist.
- The subscription plan pointer updates only after verified payment.
- Checkout key lookups are scoped to the authenticated user and compared with `checkout_request_hash`.
- Overlapping nominal cycle ranges are permitted; no exclusion constraint.

### 4.3 Razorpay transaction sequence

#### Phase 1 — local database transaction

1. Lock the existing subscription row for renewal.
2. Verify all deliveries from the previous paid cycle are complete.
3. Create the pending cycle with purchase-time snapshots, checkout idempotency key, payload hash, four varieties and selected `delivery_window_id`, status `awaiting_payment`. Validate four distinct varieties, distinct positions and the grams sum.
4. Create the local payment transaction with a unique idempotency key and NULL provider order ID.
5. Lock all four delivery slots in ascending `delivery_slots.id` order.
6. Reserve all four slots.
7. Create four `pending_payment` delivery placeholders with `reservation_expires_at`.
8. Commit.

**First subscription:** no subscription row exists yet. Before locking, look up `subscription_cycles.checkout_idempotency_key` restricted to the authenticated user. If found, compare `checkout_request_hash`: same hash returns the original checkout state without writing; different hash returns HTTP 409.

When no record exists, lock the `users` row with `SELECT ... FOR UPDATE` to serialize create-or-reuse. After acquiring the lock, repeat the user-scoped checkout-key lookup before creating the subscription or cycle. If the second lookup finds the key, return the existing checkout or HTTP 409 by the rules above; do not create another subscription or cycle.

If the second lookup still finds nothing, resolve or create the subscription, then create the cycle with `checkout_idempotency_key` and `checkout_request_hash`. The unique checkout key is the backstop if the user lock is bypassed. Then follow the same cycle, payment and slot order: create the local payment row, lock the four slots in ascending slot ID order, reserve them, create the four placeholders and commit. Do not assume a subscription lock is available before the row exists.

**Lock order everywhere:** first subscription only locks `users`; then subscription, cycle (inserted under the subscription lock), payment transaction, then delivery slots in ascending `delivery_slots.id`. Keep this order for checkout and payment verification to avoid deadlocks. Do not hold locks during Razorpay calls.

#### Phase 2 — external Razorpay request

Create the Razorpay Order only after the local transaction commits. Do not hold database transactions or row locks during external HTTP calls. Pass amount, currency, cycle reference and idempotency key. Never trust the frontend to confirm payment.

#### Phase 3 — persist the provider order

Store the returned provider order ID in a short transaction and only then return checkout information. If order creation fails, mark the payment attempt failed and run a compensating transaction that releases the four slot reservations, cancels the pending placeholders and marks the cycle `payment_expired`.

#### Payment verification and lock order

- Verify checkout signatures server-side. Verify webhook signatures against the raw request body.
- Lock records before changing payment or cycle state. Keep a consistent order: subscription, cycle, payment transaction, then delivery slots in ascending `delivery_slots.id`.
- Reconcile amount, currency, provider order, cycle and current payment state before activation.
- Activate the cycle and four deliveries exactly once. Duplicate callbacks and payment retries must be no-ops.
- Release holds and record the failed/expired outcome on failure or expiry.
- Do not activate deliveries without checking that their slot reservations are still valid.

### 4.4 Late payment after reservation expiry

Scenario: the customer reserves four slots, starts Razorpay checkout, the hold expires and releases the slots, then Razorpay reports a successful payment.

Do not activate deliveries against expired reservations. Capacity may already be sold.

Recovery considerations:

- If capacity still exists, re-reserve the original dates and window inside a transaction, then activate.
- If capacity is unavailable, place the payment in an exception/reconciliation state for an authorised operational decision.

The final refund, reschedule or substitution policy is a business decision. The slot-hold expiry duration also remains unresolved. Do not invent either.

## 5. Open database policy decisions

See `../decisions/architecture-decisions.md`. Equal versus custom variety allocation, the Friday-after-noon weekday, exact-noon cutoff, tax and delivery charge treatment, and slot-hold expiry duration remain open. The 30-day billing cycle is confirmed.

Also unresolved: whether multiple non-terminal subscriptions per customer are allowed, cancellation and refund policy for already-paid cycles, retention policy for expired unpaid cycles and payment attempts, and the recovery policy when payment succeeds after the slot hold expired (re-reserve versus refund or reschedule).

No unique constraint on `subscriptions.user_id` is added while the multiple-subscription question stays open.
