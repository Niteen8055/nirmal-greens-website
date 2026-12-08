# Database Migration Sequence

Create migrations in dependency order. The filenames below are suggested names; Laravel will add timestamps to migration filenames.

| Order | Domain | Suggested migration | Tables |
|---:|---|---|---|
| 1 | Identity | `create_users_table` | users |
| 2 | Identity | `create_customer_addresses_table` | customer_addresses |
| 3 | Identity | `create_otp_challenges_table` | otp_challenges |
| 4 | Catalog | `create_microgreens_table` | microgreens |
| 5 | Catalog | `create_subscription_plans_table` | subscription_plans |
| 6 | Scheduling | `create_delivery_schedule_rules_table` | delivery_schedule_rules |
| 7 | Scheduling | `create_delivery_windows_table` | delivery_windows |
| 8 | Scheduling | `create_delivery_slots_table` | delivery_slots |
| 9 | Subscription | `create_subscriptions_table` | subscriptions |
| 10 | Subscription | `create_subscription_cycles_table` | subscription_cycles |
| 11 | Subscription | `create_subscription_cycle_varieties_table` | subscription_cycle_varieties |
| 12 | Fulfilment | `create_delivery_slot_reservations_table` | delivery_slot_reservations |
| 13 | Fulfilment | `create_deliveries_table` | deliveries |
| 14 | Fulfilment | `create_delivery_attempts_table` | delivery_attempts |
| 15 | Fulfilment | `create_delivery_confirmation_otps_table` | delivery_confirmation_otps |
| 16 | Fulfilment | `create_delivery_audits_table` | delivery_audits |
| 17 | Billing | `create_payment_transactions_table` | payment_transactions |
| 18 | Billing | `create_payment_webhook_events_table` | payment_webhook_events |
| 19 | Notification | `create_notification_preferences_table` | notification_preferences |
| 20 | Notification | `create_notification_outbox_table` | notification_outbox |

Orders 1–16 describe the implemented launch schema. Orders 17–20 remain planned until Billing and Notification are implemented. Do not create `cultivation_batches` or `delivery_items` for the launch model.

Referenced tables must exist before their dependants. Key dependencies:

- `subscriptions` references `users` and `subscription_plans`.
- `subscription_cycles` references `subscriptions`, `subscription_plans` and `delivery_windows`. `delivery_window_id` is required, so `delivery_windows` must be created first.
- `subscription_cycle_varieties` references `subscription_cycles` and `microgreens`.
- `delivery_slots` references `delivery_windows`.
- `delivery_slot_reservations` references `subscription_cycles`, `delivery_slots` and the matching cycle variety by cycle/sequence.
- `deliveries` references `subscription_cycles`, `delivery_slot_reservations`, the matching cycle variety by cycle/sequence, `microgreens`, `customer_addresses` and `users`.
- `delivery_attempts` references `deliveries`, `delivery_slots` and `users`.
- `delivery_confirmation_otps` references `deliveries`, `delivery_attempts` and `users`.
- `delivery_audits` references `deliveries`, `delivery_slot_reservations` and `users`.
- `payment_transactions` references `users`, `subscriptions` and `subscription_cycles`.
- `notification_preferences` references `users`.

## Framework and package migrations

- Install and migrate Laravel's standard tables required by the selected application configuration.
- Run Spatie Laravel Permission migrations for roles, permissions and model assignments.
- Add Sanctum personal access token migration only if bearer tokens are needed. First-party SPA cookie authentication does not require this table.
- Redis is the selected queue/cache backend, so database-backed queue/cache tables are not required unless the driver choice changes.

## Seeders

Run seeders in this order:

1. `MicrogreenSeeder`: Broccoli, Pink Radish, Mustard, Fenugreek, Sunflower, Spinach.
2. `SubscriptionPlanSeeder`: BASICS, HEALTH, PERSONALIZED.
3. `DeliveryWindowSeeder`: MORNING 06:00–10:00, EVENING 17:00–21:00.
4. `DeliveryScheduleRuleSeeder`: all explicitly defined weekday rules; Friday after 12 PM remains inactive until clarified.
5. `RolePermissionSeeder`: initial roles; permissions are added when admin authorization is implemented.

Seeders should be idempotent (use stable codes/slugs and `updateOrCreate`/`upsert`) so they can be run safely in development and controlled deployment workflows.

Checkout cannot create a subscription cycle until `delivery_windows` and the required catalogue records exist. Foreign keys validate references; they do not create referenced rows. Run these seeders before accepting checkout traffic:

- Catalogue rows from `MicrogreenSeeder` and `SubscriptionPlanSeeder`.
- Delivery windows from `DeliveryWindowSeeder`, because `subscription_cycles.delivery_window_id` is required.
- Active schedule rules from `DeliveryScheduleRuleSeeder` before delivery dates are calculated.

## Checkout idempotency

First-subscription creation happens before a subscription row exists. Persist the checkout key on the pending cycle, not in a separate table:

- `subscription_cycles.checkout_idempotency_key` `VARCHAR(64)` nullable, with a globally unique index.
- `subscription_cycles.checkout_request_hash` `CHAR(64)` nullable, storing SHA-256 of the canonical checkout payload.
- Add a CHECK constraint: `checkout_idempotency_key` and `checkout_request_hash` are both NULL or both populated. MySQL 8.4 supports CHECK constraints.
- Hash inputs: authenticated user id, selected plan id, four selected microgreen ids in selection order, delivery window id and selected customer address id. Exclude server timestamps, reservation expiry and provider order/payment ids.
- Retry lookup: find the cycle by key and by the authenticated user through `subscription_cycles.subscription_id → subscriptions.user_id`.
- Same key and same hash while `awaiting_payment`: return the original pending cycle and checkout state. Do not create another cycle, reservation set or payment attempt.
- Same key and different hash: return HTTP 409.
- `payment_expired` cycles are not reactivated by replaying the old key. A new deliberate checkout uses a new key and creates a new cycle.
- Payment retries on an `awaiting_payment` cycle reuse the checkout key but create separate payment attempts with their own payment transaction idempotency keys.
- On a global unique-key insert violation: roll back, re-query the key scoped to the authenticated user. Same hash returns the existing checkout; different hash returns HTTP 409; another owner returns a generic HTTP 409 without identifying the owner.
- Checkout keys stay reserved for the lifetime of retained cycle records. Do not delete payment or cycle history to release a key; retention policy remains unresolved.
- Lock the user row before first-subscription create-or-reuse, then repeat the user-scoped checkout-key lookup before creating the subscription or cycle. The unique checkout key is the backstop.

Whether checkout should create or reuse a subscription, and whether a customer may hold multiple non-terminal subscriptions, remains unresolved. Do not add a unique constraint on `subscriptions.user_id` and do not assume one subscription per customer.

## Migration implementation rules

- Use foreign keys and indexes explicitly.
- Use `restrictOnDelete` or equivalent for paid cycles, transactions, deliveries and other historical records.
- Do not use cascading deletes for financial history.
- Add unique constraints for cycle number, variety selection, delivery sequence, delivery slot reservation, provider identifiers and the checkout idempotency key.
- Use decimal columns for grams and integer paise for currency.
- Keep timestamps UTC and dates/windows in the business timezone.
- Do not create `cultivation_batches` or `delivery_items` for the launch model.
- Enforce delivery audit append-only behaviour with a trigger or restricted database privileges.
- Do not put all business logic in migrations. Migrations create schema; actions/services enforce business workflows.

## Suggested implementation and verification commands

Run from `backend/` after the Laravel application has been safely initialized:

```bash
php artisan migrate:status
php artisan migrate
php artisan db:seed
php artisan migrate:rollback --step=1
```

Only run rollback commands against a disposable local/test database unless the impact has been explicitly reviewed. Never run destructive migration commands against production without a tested backup and approved deployment plan.

## Migration test checklist

- Fresh database can migrate from zero.
- Seeders can run more than once without duplicate records.
- Foreign keys reject invalid references.
- Unique constraints reject duplicate cycle numbers and delivery sequence numbers.
- Four selected varieties and four deliveries are enforced by application services.
- Each delivery is assigned the customer's selected variety for its sequence.
- Each delivery quantity equals the cycle's full plan quantity.
- Four slot reservations are all-or-none with a shared 15-minute expiry.
- Slot reservation and payment activation are transactionally safe.
- Late payment re-reserves all four original slots or none.
- Microgreen assignment, delivery date/slot and delivery-person assignment locks are enforced at their approved status boundaries.
- Delivery audit records reject update and delete.
- Rollback behaviour is verified for each migration before production use.
