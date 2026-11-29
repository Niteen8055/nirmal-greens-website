# Database Migration Sequence

Create migrations in dependency order. The filenames below are suggested names; Laravel will add timestamps to migration filenames.

| Order | Suggested migration | Tables |
|---:|---|---|
| 1 | `create_users_table` | users |
| 2 | `create_customer_addresses_table` | customer_addresses |
| 3 | `create_otp_challenges_table` | otp_challenges |
| 4 | `create_microgreens_table` | microgreens |
| 5 | `create_subscription_plans_table` | subscription_plans |
| 6 | `create_subscriptions_table` | subscriptions |
| 7 | `create_subscription_cycles_table` | subscription_cycles |
| 8 | `create_subscription_cycle_varieties_table` | subscription_cycle_varieties |
| 9 | `create_delivery_windows_table` | delivery_windows |
| 10 | `create_delivery_schedule_rules_table` | delivery_schedule_rules |
| 11 | `create_delivery_slots_table` | delivery_slots |
| 12 | `create_cultivation_batches_table` | cultivation_batches |
| 13 | `create_deliveries_table` | deliveries |
| 14 | `create_delivery_items_table` | delivery_items |
| 15 | `create_payment_transactions_table` | payment_transactions |
| 16 | `create_payment_webhook_events_table` | payment_webhook_events |
| 17 | `create_notification_preferences_table` | notification_preferences |
| 18 | `create_notification_outbox_table` | notification_outbox |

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
5. `RolePermissionSeeder`: initial roles and permissions for the admin application.

Seeders should be idempotent (use stable codes/slugs and `updateOrCreate`/`upsert`) so they can be run safely in development and controlled deployment workflows.

## Migration implementation rules

- Use foreign keys and indexes explicitly.
- Use `restrictOnDelete` or equivalent for paid cycles, transactions, deliveries and other historical records.
- Do not use cascading deletes for financial history.
- Add unique constraints for cycle number, variety selection, delivery sequence, delivery item and provider identifiers.
- Use decimal columns for grams and integer paise for currency.
- Keep timestamps UTC and dates/windows in the business timezone.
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
- Slot reservation and payment activation are transactionally safe.
- Rollback behaviour is verified for each migration before production use.
