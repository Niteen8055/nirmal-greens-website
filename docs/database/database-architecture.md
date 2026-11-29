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
| `email` | VARCHAR(191) | Nullable if phone-only; unique when present |
| `phone` | VARCHAR(20) | Normalised international format; unique when present |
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
| `billing_interval_months` | TINYINT UNSIGNED | 1 |
| `is_active` | BOOLEAN | Availability |
| `sort_order` | SMALLINT | Display order |
| timestamps | | |

Initial seed values:

| Code | Plan | Price (INR) | `price_minor` | Grams per delivery |
|---|---|---:|---:|---:|
| BASICS | Nirmal Basics | 1,499 | 149900 | 50 |
| HEALTH | Nirmal Health | 2,499 | 249900 | 100 |
| PERSONALIZED | Nirmal Personalized | 3,499 | 349900 | 200 |

Amounts are treated as monthly-cycle prices for this design. Confirm the commercial price/cadence before going live.

### Subscription

#### `subscriptions`

Represents the ongoing relationship. Columns: `id`, `user_id`, `subscription_plan_id`, `status`, `billing_mode` (manual), `started_at`, `next_cycle_due_at`, `cancelled_at`, timestamps. Suggested statuses: pending, active, payment_due, paused, cancelled, expired. Add indexes on `user_id`, `status` and `next_cycle_due_at`.

#### `subscription_cycles`

One paid entitlement/billing period under a subscription. Columns:

- `id`, `subscription_id`, `subscription_plan_id`
- `cycle_number` (unsigned integer)
- `plan_name_snapshot`
- `amount_minor`, `currency`
- `grams_per_delivery`, `deliveries_count`, `varieties_count`
- `booking_at`
- `period_start_on`, `period_end_on` (dates; cycle boundary policy must be confirmed)
- `status`, `paid_at`, timestamps

Unique index: `(subscription_id, cycle_number)`. Suggested statuses: awaiting_payment, paid, scheduled, active, completed, cancelled, payment_expired. The plan/price/quantity snapshots preserve what was purchased even if the catalogue changes later.

#### `subscription_cycle_varieties`

Stores the four distinct varieties chosen for a cycle. Columns: `id`, `subscription_cycle_id`, `microgreen_id`, `sort_order` (1–4), `grams_per_delivery`, timestamps.

Unique indexes:

- `(subscription_cycle_id, microgreen_id)` — no duplicate selected variety.
- `(subscription_cycle_id, sort_order)` — no duplicate selection position.

The sum of per-variety grams must equal the cycle's `grams_per_delivery`. This is validated by the application service in a database transaction. The allocation policy (equal or customer/admin-defined) is not yet confirmed.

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

One capacity record per date/window. Columns: `id`, `delivery_date`, `delivery_window_id`, `capacity`, `reserved_count`, `status`, timestamps. Unique index `(delivery_date, delivery_window_id)`. Reserve capacity with a transaction and row lock. `reserved_count` includes payment-pending holds and confirmed scheduled deliveries; release it when a hold expires or a delivery is cancelled before fulfilment.

### Fulfilment

#### `deliveries`

Exactly four delivery records per monthly cycle. Columns:

- `id`, `subscription_cycle_id`, `sequence_number` (1–4)
- `delivery_slot_id`, nullable `customer_address_id`
- `address_snapshot` JSON
- nullable `assigned_to_user_id`
- `status`, `reservation_expires_at`
- `arrived_at`, `harvested_at`, `delivered_at`
- nullable `delivery_notes`, timestamps

Unique index `(subscription_cycle_id, sequence_number)`. Include `pending_payment` as a status for the short reservation-hold period; after payment success, move to `scheduled`. Suggested lifecycle: pending_payment, scheduled, preparing, out_for_delivery, arrived, harvested, delivered, failed, cancelled. Keep delivery dates/slots persisted; do not silently recalculate existing orders after a rule change.

#### `cultivation_batches`

Columns: `id`, `microgreen_id`, unique `batch_code`, `sowing_date`, nullable `expected_harvest_date`, `status`, nullable `notes`, timestamps. Suggested statuses: growing, ready, harvested, discarded.

#### `delivery_items`

One row per selected variety for each delivery (four rows per delivery). Columns: `id`, `delivery_id`, `subscription_cycle_variety_id`, nullable `cultivation_batch_id`, `planned_grams`, nullable `actual_grams`, nullable `harvested_at`, notes, timestamps.

Unique index `(delivery_id, subscription_cycle_variety_id)`. This captures planned versus actual doorstep-harvested quantities and links each item to its cultivation batch where available.

### Billing

#### `payment_transactions`

Columns: `id`, `user_id`, `subscription_id`, `subscription_cycle_id`, `provider` (razorpay), `provider_order_id`, nullable `provider_payment_id`, unique `idempotency_key`, `amount_minor`, `currency`, `status`, nullable `paid_at`, nullable failure code/description, nullable JSON metadata, timestamps.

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

## 4. Important constraints and transaction boundaries

- Four different `subscription_cycle_varieties` per cycle.
- Four `deliveries` per paid cycle, numbered 1–4.
- Four `delivery_items` per delivery, one for each selected variety.
- Total per-variety grams per delivery must equal the plan's grams-per-delivery amount.
- One cycle number per subscription.
- One webhook record per provider event ID.
- One Razorpay order ID per payment transaction.
- Delivery slot reservation must lock the slot row and verify `reserved_count < capacity` before incrementing.
- Create the four pending delivery/slot reservations atomically. If one slot cannot be reserved, roll back the complete set.
- A validated payment activates all four pending deliveries once. Duplicate callbacks must not create duplicate deliveries.
- On failed/expired checkout, release all associated pending slot reservations and mark their delivery placeholders/payment attempt accordingly.

Use restrictive deletes for financial and fulfilment history. Deactivate plans and microgreens rather than deleting records referenced by previous cycles.

## 5. Open database policy decisions

See `../decisions/architecture-decisions.md`. In particular, the precise monthly cycle boundary and per-variety gram allocation policy still need owner confirmation.
