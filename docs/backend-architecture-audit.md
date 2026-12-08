# Nirmal Greens — Backend Architecture Audit

- Date: 6 December 2026
- Branch: `feature/frontend-imp-v2`
- Latest commit: `fac53f6 feat(fulfilment): add audit recorder service`
- Scope: `backend/` Laravel application and the approved documents in `docs/`

## Verification statement

This audit is source-based and read-only.

- No application source, migration, config, database record, or Git state was modified.
- No migrations, seeders, tests, or browser checks were executed.
- No test result is claimed as passing in this report.
- Existing uncommitted Phase 3 work was preserved:
  - `backend/app/Providers/AppServiceProvider.php` modified
  - `backend/app/Domain/Fulfilment/Application/Contracts/DeliverySlotReservationStore.php`
  - `backend/app/Domain/Fulfilment/Application/ReserveDeliverySlots.php`
  - `backend/app/Domain/Fulfilment/Infrastructure/Persistence/Eloquent/EloquentDeliverySlotReservationStore.php`
  - `backend/tests/Feature/Fulfilment/ReserveDeliverySlotsTest.php`

Verification legend:

- **Verified** — confirmed directly from source, migrations, routes, or configuration.
- **Partial** — code exists but the complete business rule or flow is not implemented.
- **Missing** — no implementation found.
- **Conflict** — code and approved documentation state different rules.
- **Assumption** — inferred from context; requires owner or technical approval.

Runtime limitations:

- The host CLI reports PHP 8.3.11. The backend Docker image is PHP 8.4 (`infrastructure/docker/php/Dockerfile:1`).
- Runtime tests and database queries were deliberately not run during this audit.
- Production configuration, actual migrated database state, and concurrency behaviour remain unverified.

---

## 1. Executive summary

The backend is a well-structured Laravel 13 modular-monolith foundation, not a production-ready subscription commerce backend.

### What exists and is credible

- Identity: email OTP login, hashed OTP storage, expiry, attempt limits, rate limits, soft-deleted account rejection, Sanctum session login, customer addresses, and one address policy.
- Catalog: six microgreens, three subscription plans, public list APIs, seeders, resources, and tests.
- Scheduling: delivery windows, schedule rules, delivery slots, capacity checks, and seed data.
- Subscription: subscriptions, 30-day cycle schema, cycle snapshots, four selected varieties, and checkout idempotency columns.
- Fulfilment: delivery slot reservations, deliveries, delivery attempts, delivery confirmation OTPs, delivery audits, strong composite foreign keys, and a transaction-safe reservation use case.
- Database discipline: integer minor units for money, decimal grams, UTC timestamps, `Asia/Kolkata` business timezone configuration, restrictive foreign keys, and several database CHECK constraints.

### What is missing or unsafe

- Billing is absent. There is no Razorpay integration, payment table, payment verification, webhook handling, idempotency, refund, or reconciliation.
- Checkout is absent. There is no API or use case to create a subscription, create a cycle, select varieties, choose a window, calculate delivery dates, or start checkout.
- Reservation expiry is absent. There is no scheduler command or worker to release expired holds.
- Payment race recovery is absent. The required late-payment recovery flow does not exist.
- Delivery fulfilment is largely schema-only. There is no delivery creation service, assignment service, packing lock, delivery-person workflow, delivery OTP service, rescheduling, or admin correction flow.
- Admin APIs and the React admin application are absent.
- Notification domain is empty. There is no outbox, template, retry, history, or WhatsApp integration.
- Authorization is limited to customer addresses. There are no policies for subscriptions, cycles, payments, deliveries, audits, or admin operations.
- Core business rules conflict between code and documentation. The biggest conflict is “one microgreen per delivery with full plan quantity” versus the documents’ “four varieties in every delivery with `delivery_items`”.

### Verdict

The backend is a solid Phase 1–3 foundation. It cannot accept a paid subscription order today. The next work must lock the core delivery-composition rule, complete checkout and payment, and then complete fulfilment operations.

### Domain maturity

| Domain | Status | Summary |
|---|---|---|
| Identity | Partial but usable | OTP auth and addresses work; DDD boundary is inconsistent; Bengaluru-only serviceability is not enforced. |
| Catalog | Partial | Read APIs and seed data exist; no admin management; plan model still carries a conflicting billing interval. |
| Scheduling | Skeleton | Rules, windows, slots, and capacity exist; no schedule calculator, availability API, or slot generation. |
| Subscription | Skeleton | Schema and models exist; no application use cases, APIs, lifecycle, renewal, or payment activation. |
| Fulfilment | Partial foundation | Reservation, audit, and strong schema exist; delivery operations and OTP service are missing. |
| Billing | Absent | Only an empty directory. |
| Notification | Absent | Only an empty directory; OTP email bypasses the domain. |
| Admin | Absent | No admin routes, policies, permissions, or React application. |

---

## 2. Current backend architecture

### 2.1 Technology stack

| Layer | Actual |
|---|---|
| Framework | Laravel `^13.17`, locked at `v13.44.1` (`backend/composer.json:10`, `backend/composer.lock`) |
| PHP | `^8.4` (`backend/composer.json:9`); Docker image `php:8.4-fpm-bookworm` (`infrastructure/docker/php/Dockerfile:1`) |
| Database | MySQL 8.4 (`docker-compose.yml:43-58`) |
| Cache/queue/session | Redis 7.4 configured (`docker-compose.yml:60-73`, `backend/.env.example:26-45`) |
| Authentication | Laravel Sanctum stateful SPA sessions (`backend/config/sanctum.php:21-26`, `backend/bootstrap/app.php:15-17`) |
| Authorization | Spatie Laravel Permission `^8.5`; roles seeded, permissions not seeded (`backend/composer.json:13`, `backend/database/seeders/RolePermissionSeeder.php:12-19`) |
| Testing | PHPUnit 12.5, MySQL test database `nirmal_greens_test` (`backend/phpunit.xml:26-29`) |
| API style | REST under `/api/v1` (`backend/routes/api.php:10-50`) |
| Timezone | Application UTC; business scheduling `Asia/Kolkata` (`backend/config/app.php:68`, `backend/config/business.php:4`) |

### 2.2 Actual directory structure

```text
backend/app/
├── Domain/
│   ├── Billing/                         # empty
│   ├── Catalog/
│   │   └── Infrastructure/Persistence/Eloquent/
│   ├── Fulfilment/
│   │   ├── Application/
│   │   │   ├── Contracts/
│   │   │   ├── RecordDeliveryAudit.php
│   │   │   └── ReserveDeliverySlots.php
│   │   └── Infrastructure/Persistence/Eloquent/
│   ├── Identity/
│   │   ├── Application/
│   │   ├── Infrastructure/
│   │   └── Support/
│   ├── Notification/                    # empty
│   ├── Scheduling/
│   │   └── Infrastructure/Persistence/Eloquent/
│   └── Subscription/
│       └── Infrastructure/Persistence/Eloquent/
├── Http/
│   ├── Controllers/Api/V1/
│   ├── Requests/Identity/
│   └── Resources/
├── Models/User.php
├── Policies/CustomerAddressPolicy.php
└── Providers/AppServiceProvider.php
```

The directory names imply DDD. The actual dependency direction is mixed:

- Fulfilment application code depends on application ports. This is the best boundary in the codebase.
- Identity application code imports Eloquent models, Laravel facades, Mail, DB, Hash, Str, and Spatie directly.
- Catalog controllers query Eloquent models directly.
- Subscription and Scheduling contain only persistence models. They have no application layer.
- `App\Models\User` lives outside `app/Domain/Identity`.
- Fulfilment infrastructure reads Subscription and Scheduling tables directly through `DB::table()`.

### 2.3 Actual API surface

| Method | Path | Auth | Handler |
|---|---|---|---|
| GET | `/api/v1/health` | Public | `HealthController` |
| GET | `/api/v1/catalog/microgreens` | Public | `MicrogreenController` |
| GET | `/api/v1/catalog/subscription-plans` | Public | `SubscriptionPlanController` |
| POST | `/api/v1/auth/otp/request` | Public, throttled | `AuthController@requestOtp` |
| POST | `/api/v1/auth/otp/verify` | Public, throttled | `AuthController@verifyOtp` |
| POST | `/api/v1/auth/logout` | `auth:sanctum` | `AuthController@logout` |
| GET | `/api/v1/auth/me` | `auth:sanctum` | `AuthController@me` |
| GET | `/api/v1/customer/addresses` | `auth:sanctum` | `CustomerAddressController@index` |
| POST | `/api/v1/customer/addresses` | `auth:sanctum` | `CustomerAddressController@store` |
| PATCH | `/api/v1/customer/addresses/{address}` | `auth:sanctum` | `CustomerAddressController@update` |

Routes: `backend/routes/api.php:10-50`.

There is no route for subscriptions, cycles, checkout, availability, payments, webhooks, deliveries, admin, or notifications.

### 2.4 Runtime and operations

- Nginx document root is `backend/public` (`infrastructure/nginx/default.conf:4`).
- Docker Compose has `app`, `nginx`, `mysql`, `redis`, and optional `phpmyadmin` (`docker-compose.yml:1-96`).
- There is no queue worker service and no scheduler service in Compose.
- There is no CI configuration under `.github/`.
- There is no OpenAPI specification under `docs/api/`.
- `backend/README.md` is stale: it says the current endpoint is only health (`backend/README.md:93`) and that no authentication workflow is implemented (`backend/README.md:105`). Both are false now.

---

## 3. Domain-by-domain audit

### 3.1 Identity

#### Existing implementation

- Email OTP request and verify:
  - `backend/app/Domain/Identity/Application/RequestOtp.php`
  - `backend/app/Domain/Identity/Application/VerifyOtp.php`
  - `backend/app/Http/Controllers/Api/V1/AuthController.php`
- OTP storage and hashing:
  - `backend/app/Domain/Identity/Infrastructure/Persistence/Eloquent/OtpChallenge.php`
  - `backend/database/migrations/2026_11_29_160928_create_otp_challenges_table.php`
- OTP email:
  - `backend/app/Domain/Identity/Infrastructure/Mail/OtpCodeMail.php`
- Rate limits:
  - `backend/app/Providers/AppServiceProvider.php:30-47`
- User model and roles:
  - `backend/app/Models/User.php`
  - `backend/database/seeders/RolePermissionSeeder.php`
- Address management:
  - `backend/app/Domain/Identity/Application/SaveCustomerAddress.php`
  - `backend/app/Http/Controllers/Api/V1/CustomerAddressController.php`
  - `backend/app/Policies/CustomerAddressPolicy.php`
  - `backend/database/migrations/2026_11_29_160927_create_customer_addresses_table.php`

#### Responsibilities

- Authenticate customers by email OTP.
- Create a customer account on first successful verification.
- Assign the `customer` role.
- Store customer addresses and enforce one default address per user.
- Normalize Indian phone numbers.
- Reject soft-deleted or inactive accounts.

#### Dependencies

- `App\Models\User`
- Spatie roles
- Laravel Mail, DB, Hash, Str facades
- `CustomerAddress` Eloquent model
- Session-based Sanctum authentication

#### Strengths

- OTP codes are hashed, never stored raw (`RequestOtp.php:44`).
- OTP expiry is 10 minutes (`RequestOtp.php:30`).
- Attempt limit is five (`RequestOtp.php:47`).
- OTP is single-use: consumed before login (`VerifyOtp.php:54`).
- OTP request response does not reveal account existence (`AuthController.php:22-24`).
- Per-email and per-IP throttles exist (`AppServiceProvider.php:30-47`).
- Session is regenerated after login (`AuthController.php:42-43`).
- Soft-deleted and inactive accounts are rejected (`VerifyOtp.php:56-64`).
- Address updates lock the user row and keep one default (`SaveCustomerAddress.php:16-29`, `:37-63`).
- Address update is authorized by ownership (`CustomerAddressPolicy.php:10-18`).

#### Missing functionality

- No customer profile update.
- No address delete.
- No Bengaluru-only serviceability check.
- No pincode/serviceability table or API.
- No email change or phone verification flow.
- No account deletion or data export.
- No admin customer management.
- No permissions beyond roles.
- No OTP cleanup command.

#### Architectural problems

1. **Application layer imports infrastructure and Laravel directly.**

   Evidence:
   - `RequestOtp.php:7-9` imports `DB`, `Hash`, `Mail`, `Str`.
   - `VerifyOtp.php:8-12` imports `DB`, `Hash`, `Str`, `ValidationException`, Spatie `Role`, and `App\Models\User`.
   - `SaveCustomerAddress.php:7` imports `DB`.

   Why it is a problem: the Application layer cannot be tested or reused without Laravel and Eloquent. This violates `backend/AGENTS.md:19-24`.

   Recommendation: introduce narrow ports only where they add value: OTP delivery, user provisioning, address persistence. Do not build a repository for every model. Refactor when the Identity domain is next changed.

2. **`User` is outside the Identity domain.**

   Evidence: `backend/app/Models/User.php:1-19`; no `app/Domain/Identity/Infrastructure/Persistence/Eloquent/User.php`.

   Why it is a problem: the root `Models` directory becomes a second architectural centre and creates inconsistent ownership.

   Recommendation: move `User` into Identity infrastructure when the next Identity change is approved, or explicitly document it as a shared identity model.

3. **OTP challenge consumption happens before all account checks.**

   Evidence: `VerifyOtp.php:54` consumes the challenge, then `:56-103` checks soft deletion, status, name, and phone uniqueness.

   Why it is a problem: a new user who omits a name, or a user who supplies a duplicate phone, loses the OTP and must request a new one. This is poor UX and increases email traffic.

   Recommendation: validate account-creation inputs before consuming the challenge, or keep the challenge active on non-security failures.

4. **OTP request has a check-then-insert race.**

   Evidence: `RequestOtp.php:18-27` checks the latest challenge, then `:32-51` inserts inside a transaction. There is no unique active-challenge constraint (`otp_challenges` migration:25-26).

   Why it is a problem: concurrent requests for the same email can create multiple active challenges. The rate limiter reduces the window but does not remove it.

   Recommendation: use a per-identifier lock or a unique partial index strategy. At minimum, lock the user or a dedicated OTP key row during request creation.

5. **No Bengaluru-only enforcement.**

   Evidence: `StoreCustomerAddressRequest.php:35-39` validates city, state, and Indian pincode format only. `customer_addresses` migration:21-23 defaults city/state but adds no serviceability constraint.

   Why it is a problem: the approved business model is Bengaluru-only delivery. Any Indian address can be saved.

   Recommendation: add a serviceability policy and validation before checkout. Do not hardcode a pincode list in a controller.

6. **No database guarantee of one default address per user.**

   Evidence: `customer_addresses` migration:27-30 has `is_default` and a non-unique index only. The application enforces one default (`SaveCustomerAddress.php:21-28`).

   Why it is a problem: direct writes, imports, or future admin tools can create multiple defaults.

   Recommendation: enforce with a transaction and a partial unique index if MySQL supports the chosen form, or add an explicit invariant test and admin validation.

#### Risks

- P1: DDD boundary erosion in Identity.
- P1: Bengaluru serviceability missing.
- P2: OTP consumption on validation failure.
- P2: OTP request race.
- P2: Multiple default addresses possible outside the application.
- P3: Stale backend README.

#### Recommended improvements

- Keep the working OTP flow. Do not rewrite it.
- Extract OTP delivery and user provisioning ports only when touching the domain.
- Add serviceability validation before checkout.
- Add an OTP cleanup command and retention policy.
- Add address delete with delivery-history protection.
- Add admin customer APIs with policies.

---

### 3.2 Catalog

#### Existing implementation

- Models:
  - `backend/app/Domain/Catalog/Infrastructure/Persistence/Eloquent/Microgreen.php`
  - `backend/app/Domain/Catalog/Infrastructure/Persistence/Eloquent/SubscriptionPlan.php`
- Controllers:
  - `backend/app/Http/Controllers/Api/V1/Catalog/MicrogreenController.php`
  - `backend/app/Http/Controllers/Api/V1/Catalog/SubscriptionPlanController.php`
- Resources:
  - `backend/app/Http/Resources/Catalog/MicrogreenResource.php`
  - `backend/app/Http/Resources/Catalog/SubscriptionPlanResource.php`
- Migrations:
  - `backend/database/migrations/2026_11_26_180704_create_microgreens_table.php`
  - `backend/database/migrations/2026_11_29_150025_create_subscription_plans_table.php`
- Seeders:
  - `backend/database/seeders/MicrogreenSeeder.php`
  - `backend/database/seeders/SubscriptionPlanSeeder.php`

#### Responsibilities

- Expose available microgreens.
- Expose active subscription plans.
- Preserve plan price, weight, delivery count, and variety count.
- Seed the approved six microgreens and three plans.

#### Dependencies

- None outside Catalog, except HTTP controllers.

#### Strengths

- Public read APIs are simple and ordered deterministically (`MicrogreenController.php:14-18`, `SubscriptionPlanController.php:14-18`).
- Unique microgreen slug and plan code (`microgreens` migration:18, `subscription_plans` migration:13).
- Money is integer minor units (`subscription_plans` migration:16).
- Weights are `DECIMAL(8,2)` (`subscription_plans` migration:18).
- Plan model rejects non-positive price and weight (`SubscriptionPlan.php:35-46`).
- Seed data matches the approved plans and prices (`SubscriptionPlanSeeder.php:12-52`).

#### Missing functionality

- No admin create/update/deactivate endpoints.
- No product images, nutrition, availability windows, or individual pricing.
- No plan change history.
- No catalogue cache.
- No pagination, filters, or search.
- No public plan detail endpoint.
- No availability enforcement at checkout.

#### Architectural problems

1. **Controllers query Eloquent directly.**

   Evidence: `MicrogreenController.php:14-18`, `SubscriptionPlanController.php:14-18`.

   Why it is a problem: read-only catalog queries are simple, so this is acceptable short term. It becomes a problem when pricing, availability, or admin rules are added.

   Recommendation: introduce a Catalog application query only when the read model grows. Do not add a repository for two trivial list endpoints.

2. **Plan model carries a conflicting billing interval.**

   Evidence: `subscription_plans` migration:21 adds `billing_interval_months`; `SubscriptionPlanResource.php:29` exposes it; `docs/database/database-architecture.md:65` says plans do not store a billing interval because billing is fixed at 30 days.

   Why it is a problem: clients can infer monthly billing, which conflicts with the approved fixed 30-day cycle.

   Recommendation: remove the field in a later migration or mark it deprecated and stop exposing it. Do not use it to calculate billing.

3. **Plan model validates only two fields.**

   Evidence: `SubscriptionPlan.php:35-46` checks price and grams only. It does not enforce `deliveries_per_cycle = 4`, `varieties_per_delivery = 4`, `billing_interval_months = 1`, or `currency = INR`.

   Why it is a problem: seeders or admin tools can create plans that break the subscription assumptions.

   Recommendation: add application validation and, where stable, database CHECK constraints.

#### Risks

- P2: Billing interval conflict.
- P2: Incomplete plan invariants.
- P3: No admin catalogue management.
- P3: No pagination or cache.

#### Recommended improvements

- Keep the public read endpoints.
- Add admin catalogue APIs with policies.
- Remove or deprecate `billing_interval_months`.
- Add plan invariants and tests.
- Add checkout-time plan availability validation.

---

### 3.3 Scheduling

#### Existing implementation

- Models:
  - `backend/app/Domain/Scheduling/Infrastructure/Persistence/Eloquent/DeliveryScheduleRule.php`
  - `backend/app/Domain/Scheduling/Infrastructure/Persistence/Eloquent/DeliveryWindow.php`
  - `backend/app/Domain/Scheduling/Infrastructure/Persistence/Eloquent/DeliverySlot.php`
- Migrations:
  - `backend/database/migrations/2026_12_03_024611_create_delivery_schedule_rules_table.php`
  - `backend/database/migrations/2026_12_03_024612_create_delivery_windows_table.php`
  - `backend/database/migrations/2026_12_03_024613_create_delivery_slots_table.php`
- Seeders:
  - `backend/database/seeders/DeliveryWindowSeeder.php`
  - `backend/database/seeders/DeliveryScheduleRuleSeeder.php`

#### Responsibilities

- Store booking weekday/cutoff rules.
- Store morning and evening windows.
- Store date/window capacity.
- Prevent overbooking through capacity and `reserved_count`.

#### Dependencies

- None outside Scheduling, except Fulfilment reads slots.

#### Strengths

- Two approved windows are seeded (`DeliveryWindowSeeder.php:14-33`).
- Schedule rules cover defined branches and leave Friday after noon inactive (`DeliveryScheduleRuleSeeder.php:14-24`, especially `:21`).
- Unique `(delivery_date, delivery_window_id)` (`delivery_slots` migration:28).
- Database CHECK constraints enforce positive capacity and `0 <= reserved_count <= capacity` (`delivery_slots` migration:31-37).
- Model validation duplicates the capacity invariants for application writes (`DeliverySlot.php:17-31`).
- `availableCapacity()` is a clear read helper (`DeliverySlot.php:50-53`).

#### Missing functionality

- No schedule calculator that converts booking time to first delivery date.
- No cutoff evaluator.
- No Friday-after-noon rejection service.
- No exact-noon policy implementation.
- No slot generation command.
- No availability API.
- No holiday/blackout dates.
- No slot capacity admin API.
- No window active validation at checkout beyond reservation-time check.
- No slot date future validation.

#### Architectural problems

1. **Rules are stored but not evaluated.**

   Evidence: `DeliveryScheduleRule.php` only has an `active` scope (`:35-39`). There is no service or application handler that reads rules and calculates dates. The only date validation is the seven-day spacing check in `ReserveDeliverySlots.php:166-177`.

   Why it is a problem: a client can submit any four dates with seven-day spacing, including dates that violate the approved first-delivery rule.

   Recommendation: add a pure `ScheduleCalculator` domain service and an availability query. Keep the database rules as configuration.

2. **No active-window check per slot at creation time.**

   Evidence: `ReserveDeliverySlots.php:80-84` checks the cycle window is active, and `:86-94` checks every slot uses the same window. It does not check the slot's window row is active independently. The cycle window check makes this indirectly safe today, but it is fragile if windows are changed.

   Why it is a problem: future code could reserve slots for a window that was deactivated after the cycle was created.

   Recommendation: validate the slot window row inside the same lock and transaction.

3. **No future-date validation.**

   Evidence: `ReserveDeliverySlots.php:166-177` validates spacing only.

   Why it is a problem: past or same-day slots can be reserved if the caller supplies them.

   Recommendation: reject slots before the allowed first-delivery date.

4. **Hardcoded business timezone.**

   Evidence: `ReserveDeliverySlots.php:15` hardcodes `Asia/Kolkata`; `config/business.php:4` already provides the value.

   Why it is a problem: configuration drift and duplicated policy.

   Recommendation: inject or read `config('business.timezone')` at the application boundary.

#### Risks

- P1: Schedule rules not enforced.
- P1: No availability API.
- P2: No future-date validation.
- P2: Hardcoded timezone.
- P2: No slot generation.

#### Recommended improvements

- Build `ScheduleCalculator` with explicit tests for every weekday/cutoff branch.
- Build `GET /api/v1/delivery-windows` and `GET /api/v1/delivery-availability`.
- Add an admin slot generation command.
- Validate slot dates and windows inside reservation creation.
- Keep Friday-after-noon inactive until the owner decides.

---

### 3.4 Subscription

#### Existing implementation

- Models:
  - `backend/app/Domain/Subscription/Infrastructure/Persistence/Eloquent/Subscription.php`
  - `backend/app/Domain/Subscription/Infrastructure/Persistence/Eloquent/SubscriptionCycle.php`
  - `backend/app/Domain/Subscription/Infrastructure/Persistence/Eloquent/SubscriptionCycleVariety.php`
- Migrations:
  - `backend/database/migrations/2026_12_04_022234_create_subscriptions_table.php`
  - `backend/database/migrations/2026_12_04_022235_create_subscription_cycles_table.php`
  - `backend/database/migrations/2026_12_04_022236_create_subscription_cycle_varieties_table.php`

#### Responsibilities

- Represent the ongoing customer relationship.
- Represent one separately paid 30-day cycle.
- Snapshot plan name, amount, currency, grams, delivery count, and variety count.
- Store the four selected cycle varieties.
- Store checkout idempotency key and request hash.

#### Dependencies

- Catalog `SubscriptionPlan`
- Scheduling `DeliveryWindow`
- Identity `User`

#### Strengths

- 30-day duration field exists with default 30 (`subscription_cycles` migration:34).
- Plan snapshots exist (`subscription_cycles` migration:28-33).
- Unique `(subscription_id, cycle_number)` (`subscription_cycles` migration:42).
- Globally unique nullable checkout key (`subscription_cycles` migration:43).
- Checkout key/hash pairing CHECK (`subscription_cycles` migration:53-58).
- Four variety positions and distinct microgreens are enforced (`subscription_cycle_varieties` migration:19-20).
- Overlapping nominal cycle periods are intentionally allowed; no exclusion constraint.
- Foreign keys use RESTRICT for history protection (`subscription_cycles` migration:48-50, `subscription_cycle_varieties` migration:23-24).

#### Missing functionality

- No `CreateSubscription` use case.
- No `CreateCycle` use case.
- No variety selection service.
- No grams-sum validation.
- No plan-change handling.
- No renewal eligibility check.
- No cycle activation after payment.
- No cycle completion logic.
- No cancellation or expiry logic.
- No customer subscription APIs.
- No admin subscription APIs.
- No payment-date derivation of `period_start_on`, `period_end_on`, or `next_cycle_due_on`.
- No `payment_received_pending_scheduling` workflow.

#### Architectural problems

1. **Schema without application behaviour.**

   Evidence: `backend/app/Domain/Subscription/` contains only Infrastructure persistence models. No Application directory exists.

   Why it is a problem: the most important business rules live only in documents. The code cannot create a valid cycle, select varieties, validate grams, or activate a paid cycle.

   Recommendation: add application use cases for checkout creation, renewal, activation, and completion. Keep models as persistence only.

2. **No grams-sum invariant.**

   Evidence: `SubscriptionCycleVariety.php` casts grams (`:27`) but has no validation. The docs require the four variety grams to sum to the cycle grams (`docs/database/database-architecture.md:166`, `docs/business-rules/subscription-rules.md:29`).

   Why it is a problem: invalid allocations can be persisted. Tests currently use `12.50` per variety while deliveries use the full plan quantity (`ReserveDeliverySlotsTest.php:450-456`, `DeliveryTest.php:385-390`). This is inconsistent with either interpretation.

   Recommendation: resolve the composition rule first, then enforce the correct invariant in the cycle creation use case and database where stable.

3. **No renewal gate.**

   Evidence: no code checks previous cycle deliveries before creating a new cycle.

   Why it is a problem: a customer could create a new cycle while the previous cycle is incomplete, violating ADR-013.

   Recommendation: enforce in `CreateCycle` inside the subscription lock.

4. **Status columns are unconstrained strings.**

   Evidence: `subscriptions.status` (`subscriptions` migration:15) and `subscription_cycles.status` (`subscription_cycles` migration:39) have no CHECK constraints or enums.

   Why it is a problem: typos and invalid states can be persisted. Payment recovery states can drift.

   Recommendation: define approved status constants and application transitions. Add CHECK constraints once the status set is stable.

5. **Plan billing interval conflict.**

   Evidence: `billing_interval_months` (`subscription_plans` migration:21) is exposed by the API (`SubscriptionPlanResource.php:29`) but the approved cycle is fixed at 30 days (`docs/decisions/architecture-decisions.md:83-107`).

   Why it is a problem: clients may compute monthly renewals instead of 30-day cycles.

   Recommendation: remove/deprecate and stop exposing it.

#### Risks

- P0: No cycle creation or activation; checkout cannot work.
- P0: No payment-date billing logic.
- P1: No renewal gate.
- P1: No grams/quantity invariant.
- P1: Core composition rule conflict.
- P2: Unconstrained statuses.
- P2: Billing interval conflict.

#### Recommended improvements

- Lock the delivery composition rule.
- Build cycle creation with snapshots, four varieties, window, address, and idempotency.
- Build payment activation that sets `paid_at`, `period_start_on`, `period_end_on`, and `next_cycle_due_on`.
- Build renewal eligibility.
- Add status constants and transition tests.
- Remove the monthly billing field.

---

### 3.5 Fulfilment

#### Existing implementation

- Application:
  - `backend/app/Domain/Fulfilment/Application/RecordDeliveryAudit.php`
  - `backend/app/Domain/Fulfilment/Application/ReserveDeliverySlots.php` (uncommitted)
- Contracts:
  - `backend/app/Domain/Fulfilment/Application/Contracts/DeliveryAuditWriter.php`
  - `backend/app/Domain/Fulfilment/Application/Contracts/DeliverySlotReservationStore.php` (uncommitted)
- Infrastructure:
  - `backend/app/Domain/Fulfilment/Infrastructure/Persistence/Eloquent/DeliveryAudit.php`
  - `backend/app/Domain/Fulfilment/Infrastructure/Persistence/Eloquent/EloquentDeliveryAuditWriter.php`
  - `backend/app/Domain/Fulfilment/Infrastructure/Persistence/Eloquent/EloquentDeliverySlotReservationStore.php` (uncommitted)
- Migrations:
  - `backend/database/migrations/2026_12_04_184325_create_delivery_slot_reservations_table.php`
  - `backend/database/migrations/2026_12_04_185239_create_deliveries_table.php`
  - `backend/database/migrations/2026_12_04_190648_create_delivery_attempts_table.php`
  - `backend/database/migrations/2026_12_04_191313_create_delivery_confirmation_otps_table.php`
  - `backend/database/migrations/2026_12_04_191741_create_delivery_audits_table.php`
  - `backend/database/migrations/2026_12_04_192722_add_fulfilment_schema_integrity_constraints.php`

#### Responsibilities

- Reserve four delivery slots atomically.
- Hold capacity for checkout.
- Record immutable delivery audit events.
- Represent deliveries, attempts, confirmation OTPs, and audit history.
- Support assignment, packing, dispatch, delivery, failure, and rescheduling.

#### Strengths

- Reservation creation runs inside one transaction (`ReserveDeliverySlots.php:38-140`).
- Locks cycle, subscription, and slots before checking capacity (`ReserveDeliverySlots.php:44-94`).
- Locks slots in ascending ID order to reduce deadlock risk (`EloquentDeliverySlotReservationStore.php:59-84`).
- Rejects duplicate slot IDs (`ReserveDeliverySlots.php:158-160`).
- Rejects missing or duplicate sequences (`ReserveDeliverySlots.php:68-72`).
- Rejects slots from another window (`ReserveDeliverySlots.php:86-89`).
- Rejects inactive windows (`ReserveDeliverySlots.php:82-84`).
- Rejects full slots (`ReserveDeliverySlots.php:91-93`).
- Enforces exactly seven-day spacing (`ReserveDeliverySlots.php:166-177`).
- Creates four held reservations and four audit events in one transaction (`ReserveDeliverySlots.php:106-137`).
- Audit writer validates actor types and references (`RecordDeliveryAudit.php:30-44`).
- Audit writer verifies delivery/reservation pair consistency (`EloquentDeliveryAuditWriter.php:21-29`).
- Strong composite foreign keys prevent mismatched cycle/sequence/variety pairs:
  - `delivery_slot_reservations` migration:53-59
  - `deliveries` migration:49-68
  - `delivery_attempts` migration:47-60
  - `delivery_confirmation_otps` migration:43-59
  - `delivery_audits` migration:41-57
  - `add_fulfilment_schema_integrity_constraints.php:58-81`
- Failure reason is required for failed attempts (`delivery_attempts` migration:70-71).
- Confirmation OTP attempts are capped at five (`delivery_confirmation_otps` migration:67-68).
- Audit reference rule requires a delivery or reservation (`delivery_audits` migration:65-66).
- Audit `created_at` is non-null with a database default (`add_fulfilment_schema_integrity_constraints.php:54`).

#### Missing functionality

- No `Delivery` Eloquent model.
- No `DeliveryAttempt` Eloquent model.
- No `DeliveryConfirmationOtp` Eloquent model.
- No `DeliverySlotReservation` Eloquent model.
- No delivery creation service after payment.
- No customer-specific allocation service.
- No admin assignment service.
- No “modify until Packed” rule.
- No “locked after Packed” rule.
- No delivery-person workflow.
- No email OTP generation/verification service.
- No delivery failure service beyond the database constraint.
- No rescheduling service.
- No admin correction service.
- No audit immutability enforcement.
- No delivery API.
- No delivery history API.
- No delivery tracking.
- No release/expiry worker for holds.
- No capacity decrement path.

#### Architectural problems

1. **Core business rule conflict: one microgreen per delivery versus four varieties per delivery.**

   Evidence:
   - Actual schema: `deliveries` has one `assigned_microgreen_id` and one `quantity_grams` (`deliveries` migration:25-26). There is no `delivery_items` table.
   - Actual reservation schema ties each reservation sequence to one cycle variety (`delivery_slot_reservations` migration:53-59).
   - Tests create one delivery per sequence with `quantity_grams = plan grams` (`DeliveryTest.php:385-390`).
   - Documents still say four varieties are included in every delivery and four `delivery_items` rows exist per delivery (`docs/business-rules/subscription-rules.md:35`, `:48`, `:60`; `docs/database/database-architecture.md:191-213`; `docs/decisions/architecture-decisions.md:35-39`).
   - Tests still create cycle variety grams as `12.50`, which reflects the old equal-split model (`ReserveDeliverySlotsTest.php:450-456`, `DeliveryTest.php:369-376`).

   Why it is a problem: the implementation and the approved documents describe different products. Building checkout or delivery creation now would encode one interpretation and make the other expensive to recover.

   Recommendation: owner decision lock before further fulfilment code. Confirm “one microgreen per delivery with full plan quantity”, update the documents, and define whether `subscription_cycle_varieties.grams_per_delivery` means full plan grams or an allocation. Add an invariant test that `deliveries.quantity_grams == subscription_cycles.grams_per_delivery`.

2. **Reservation use case is uncommitted and not exposed.**

   Evidence: `git status` shows `ReserveDeliverySlots.php`, its contract, store, test, and provider binding as uncommitted. `routes/api.php` has no checkout route.

   Why it is a problem: the only transaction-safe reservation path is not part of the shipped API.

   Recommendation: review, test, and commit Phase 3 Deliverable A before checkout work.

3. **No subscription status check.**

   Evidence: `ReserveDeliverySlots.php:50-58` checks ownership only. `EloquentDeliverySlotReservationStore.php:32-40` returns only `user_id`. It does not check `subscriptions.status`.

   Why it is a problem: a cancelled or expired subscription with an `awaiting_payment` cycle can still reserve slots.

   Recommendation: return and validate subscription status inside the lock.

4. **No previous-cycle completion gate.**

   Evidence: `ReserveDeliverySlots.php:60-66` checks only cycle status and existing reservations.

   Why it is a problem: a new cycle can be reserved while the previous cycle is incomplete.

   Recommendation: enforce the renewal gate in the cycle creation use case, not only in reservation creation.

5. **No schedule rule validation.**

   Evidence: `ReserveDeliverySlots.php:166-177` validates spacing only. It does not call a schedule calculator.

   Why it is a problem: arbitrary seven-day-apart dates can be reserved.

   Recommendation: calculate dates server-side and validate the submitted slots against the calculation.

6. **No future-date validation.**

   Evidence: same spacing-only validation.

   Why it is a problem: past slots can be reserved.

   Recommendation: reject dates before the allowed first delivery date.

7. **No capacity release path.**

   Evidence: `incrementReservedCount()` exists (`EloquentDeliverySlotReservationStore.php:94-99`). There is no decrement/release method.

   Why it is a problem: expired or failed holds can permanently consume capacity unless a future worker implements release correctly.

   Recommendation: add release in the expiry worker and payment-failure path, under the same lock order.

8. **Reservation timestamps are not populated.**

   Evidence: `createHeldReservation()` inserts only business columns (`EloquentDeliverySlotReservationStore.php:107-115`). `timestamps()` columns are nullable, so the insert succeeds with null `created_at`/`updated_at`.

   Why it is a problem: operational queries and audit reconstruction lose creation time.

   Recommendation: set timestamps explicitly or use an Eloquent model.

9. **Audit immutability is not enforced.**

   Evidence: `delivery_audits` migration:20-58 has no trigger or permission restriction. `DeliveryAudit.php:18-34` has no guard against update/delete.

   Why it is a problem: the approved rule says audit records are immutable. A bug or admin tool can rewrite history.

   Recommendation: add database-level protection (trigger or restricted privileges) and an application policy that forbids update/delete.

10. **Generic exceptions will become HTTP 500.**

    Evidence: `ReserveDeliverySlots.php` throws `RuntimeException` and `InvalidArgumentException` for business conflicts (`:47`, `:53`, `:57`, `:61`, `:65`, `:71`, `:77`, `:83`, `:92`, `:149`, `:154`, `:159`, `:174`, `:188`).

    Why it is a problem: once exposed through a controller, business conflicts become server errors unless every controller catches them.

    Recommendation: introduce domain/application exceptions and one HTTP exception mapper with stable error codes.

11. **Cross-domain raw table access.**

    Evidence: `EloquentDeliverySlotReservationStore.php:19-40` reads `subscription_cycles` and `subscriptions`; `:49-57` reads `subscription_cycle_varieties`; `:59-84` reads `delivery_slots`.

    Why it is a problem: Fulfilment knows Subscription and Scheduling table shapes. This is acceptable for a transactional reservation store only if it is an explicit, documented boundary.

    Recommendation: keep the store as a deliberate cross-domain transaction adapter, or move cycle/subscription reads behind Subscription application ports. Do not duplicate the logic.

12. **Lock order differs from the database document.**

    Evidence: current order is cycle (`ReserveDeliverySlots.php:44`), then subscription (`:50`), then slots (`:74`). `docs/database/database-architecture.md:321` recommends subscription, then cycle, then payment, then slots.

    Why it is a problem: payment verification and expiry workers that follow the document can deadlock with reservation creation.

    Recommendation: choose one global lock order and use it in reservation, payment activation, expiry, and admin operations. Document it in code and tests.

#### Risks

- P0: Core composition rule conflict.
- P0: No expiry or release path.
- P0: No payment activation or late-payment recovery.
- P1: Reservation use case uncommitted and unexposed.
- P1: No subscription status or renewal gate.
- P1: No schedule rule enforcement.
- P1: No delivery operations or OTP service.
- P1: Audit immutability not enforced.
- P1: Generic exceptions.
- P2: Missing timestamps.
- P2: Lock order conflict.
- P2: Missing Eloquent models.

#### Recommended improvements

- Lock the composition rule and update docs/tests.
- Commit Phase 3 Deliverable A after review.
- Add subscription status and renewal gates.
- Add schedule calculation and future-date validation.
- Add release/expiry worker.
- Add delivery creation on payment.
- Add assignment/packing lock, delivery OTP, failure, reschedule, and admin correction.
- Add audit immutability protection.
- Add domain exceptions and HTTP mapping.

---

### 3.6 Billing

#### Existing implementation

- Empty directory: `backend/app/Domain/Billing/.gitkeep`.
- No payment migrations.
- No Razorpay configuration in `backend/config/services.php:17-36`.
- No payment routes in `backend/routes/api.php`.
- No payment application code.
- No webhook handling.

#### Responsibilities required

- Create local payment transactions before provider calls.
- Create Razorpay Orders.
- Verify checkout signatures.
- Verify webhook signatures.
- Process duplicate webhooks idempotently.
- Reconcile amount, currency, order, cycle, and payment state.
- Activate a cycle exactly once.
- Record failures, refunds, and reconciliation outcomes.

#### Missing functionality

- `payment_transactions` table.
- `payment_webhook_events` table.
- Razorpay client adapter.
- Order creation.
- Signature verification.
- Webhook endpoint.
- Idempotency keys.
- Provider event deduplication.
- Payment status transitions.
- Refund records.
- Reconciliation reporting.
- Admin payment visibility.
- Payment failure recovery.
- Late-payment recovery.
- Payment-related audit.

#### Architectural problems

1. **No billing domain at all.**

   Evidence: `backend/app/Domain/Billing/.gitkeep`; no payment files under `backend/app`; no payment migrations.

   Why it is a problem: the business cannot collect money, verify payment, or activate a paid cycle.

   Recommendation: implement Billing before any commercial launch. Do not put Razorpay calls in controllers.

2. **No webhook signature or replay protection.**

   Evidence: no webhook route, no `payment_webhook_events` table, no signature verification code.

   Why it is a problem: payment state can be forged or replayed.

   Recommendation: verify raw-body signatures and persist unique `(provider, provider_event_id)` events before processing.

3. **No idempotency.**

   Evidence: `subscription_cycles` has a checkout key (`subscription_cycles` migration:25-26, `:43`, `:53-58`), but no payment transaction idempotency key and no webhook event ID.

   Why it is a problem: duplicate order creation, duplicate verification, or duplicate webhooks can activate a cycle twice or create duplicate deliveries.

   Recommendation: add payment transaction and webhook event idempotency as designed in `docs/business-rules/payment-rules.md:27-36`.

4. **No late-payment recovery.**

   Evidence: no code for re-reserving original slots after hold expiry, no `payment_received_pending_scheduling` workflow, no admin replacement scheduling.

   Why it is a problem: a customer can pay after the hold expires. The required recovery path is absent.

   Recommendation: implement the required recovery flow exactly:
   - attempt all four original slots atomically;
   - reserve all or none;
   - set the cycle to `payment_received_pending_scheduling` if any slot is unavailable;
   - let an admin schedule four replacement slots atomically.

#### Risks

- P0: Cannot collect or verify payments.
- P0: No webhook security.
- P0: No idempotency.
- P0: No payment race recovery.
- P1: No refunds or reconciliation.
- P1: No admin payment visibility.

#### Recommended improvements

- Add payment tables and a Razorpay adapter behind an application port.
- Implement order creation after the local transaction commits.
- Implement checkout verification and webhook verification.
- Implement idempotent activation.
- Implement expiry and late-payment recovery.
- Add reconciliation and refund records.

---

### 3.7 Notification

#### Existing implementation

- Empty directory: `backend/app/Domain/Notification/.gitkeep`.
- Auth OTP email is sent directly from Identity (`RequestOtp.php:53`, `OtpCodeMail.php`).
- No notification tables.
- No WhatsApp integration.
- No outbox, templates, retries, or history.

#### Responsibilities required

- Email and WhatsApp notifications.
- Templates and localization.
- Opt-in/opt-out preferences.
- Outbox persistence.
- Queue processing.
- Retry/backoff.
- Deduplication.
- Delivery history.
- Operational visibility.

#### Missing functionality

- `notification_preferences` table.
- `notification_outbox` table.
- Notification application service.
- Channel adapters.
- Template registry.
- Queue jobs.
- Retry policy.
- Delivery OTP email.
- Renewal reminders.
- Payment receipts.
- Delivery updates.
- WhatsApp opt-in and approved templates.

#### Architectural problems

1. **Identity sends mail directly.**

   Evidence: `RequestOtp.php:53` calls `Mail::to(...)->send(...)`.

   Why it is a problem: OTP delivery bypasses the future Notification domain. There is no retry, outbox, history, or consistent template management.

   Recommendation: keep the direct mail for now if it works, but move it behind a `NotificationSender` port when Notification is implemented. Do not build a second mail system.

2. **No outbox or retry.**

   Evidence: no notification tables, no jobs, no queue worker in Compose.

   Why it is a problem: email/WhatsApp failures are invisible and unrecoverable.

   Recommendation: add outbox + queue jobs + failed-job monitoring.

#### Risks

- P1: No notification reliability.
- P1: No WhatsApp support.
- P2: OTP mail bypasses domain.
- P2: No notification history.

#### Recommended improvements

- Build Notification after Billing and delivery operations.
- Use the outbox pattern with deduplication keys.
- Keep provider secrets in environment variables.
- Add queue workers and failed-job alerts.

---

## 4. Architecture dependency diagram

### 4.1 Actual dependency flow

```mermaid
flowchart TB
    subgraph HTTP
        AuthController
        AddressController[CustomerAddressController]
        CatalogControllers[Catalog Controllers]
        HealthController
    end

    subgraph IdentityApplication[Identity Application]
        RequestOtp
        VerifyOtp
        SaveCustomerAddress
    end

    subgraph FulfilmentApplication[Fulfilment Application]
        ReserveDeliverySlots
        RecordDeliveryAudit
    end

    subgraph FulfilmentPorts[Fulfilment Ports]
        DeliverySlotReservationStore
        DeliveryAuditWriter
    end

    subgraph Infrastructure
        UserModel[App Models User]
        OtpChallenge
        CustomerAddress
        Microgreen
        SubscriptionPlan
        DeliveryWindow
        DeliverySlot
        Subscription
        SubscriptionCycle
        SubscriptionCycleVariety
        DeliveryAudit
        EloquentReservationStore[EloquentDeliverySlotReservationStore]
        EloquentAuditWriter[EloquentDeliveryAuditWriter]
    end

    subgraph External
        Mail
        MySQL[(MySQL)]
    end

    AuthController --> RequestOtp
    AuthController --> VerifyOtp
    AddressController --> SaveCustomerAddress
    CatalogControllers --> Microgreen
    CatalogControllers --> SubscriptionPlan

    RequestOtp --> OtpChallenge
    RequestOtp --> Mail
    RequestOtp --> MySQL
    VerifyOtp --> OtpChallenge
    VerifyOtp --> UserModel
    SaveCustomerAddress --> UserModel
    SaveCustomerAddress --> CustomerAddress

    ReserveDeliverySlots --> DeliverySlotReservationStore
    ReserveDeliverySlots --> RecordDeliveryAudit
    RecordDeliveryAudit --> DeliveryAuditWriter
    DeliverySlotReservationStore -. implemented by .-> EloquentReservationStore
    DeliveryAuditWriter -. implemented by .-> EloquentAuditWriter

    EloquentReservationStore --> SubscriptionCycle
    EloquentReservationStore --> Subscription
    EloquentReservationStore --> SubscriptionCycleVariety
    EloquentReservationStore --> DeliverySlot
    EloquentAuditWriter --> DeliveryAudit

    UserModel --> CustomerAddress
    Subscription --> SubscriptionCycle
    SubscriptionCycle --> SubscriptionCycleVariety
    SubscriptionCycle --> DeliveryWindow
    SubscriptionCycleVariety --> Microgreen
    DeliverySlot --> DeliveryWindow
```

### 4.2 Actual domain dependency matrix

| Domain | Depends on | Dependency style |
|---|---|---|
| Identity | User model, Spatie, Laravel facades | Direct framework coupling |
| Catalog | None | Eloquent in controllers |
| Scheduling | None | Eloquent models only |
| Subscription | Catalog, Scheduling, Identity | Eloquent relations |
| Fulfilment | Subscription tables, Scheduling tables, Catalog microgreens, Identity users | Mixed: application ports + raw DB cross-domain reads |
| Billing | None | Absent |
| Notification | None | Absent |

### 4.3 Boundary assessment

| Boundary | Status | Evidence |
|---|---|---|
| Controllers thin | Mostly pass | `AuthController`, `CustomerAddressController`, `Catalog` controllers are small |
| Application use cases | Partial | Identity and Fulfilment have them; Subscription and Scheduling do not |
| Domain owns rules | Partial | Some model validation; most rules are absent or only in docs |
| Infrastructure implements persistence | Partial | Eloquent models are under Infrastructure, but Application imports them |
| Dependency inversion | Partial | Fulfilment ports are good; Identity/Catalog bypass ports |
| Cross-domain explicit | Partial | Fulfilment uses an application port but raw cross-domain table reads |
| Transaction ownership | Partial | Reservation owns a transaction; audit requires caller transaction but cannot enforce it |
| No fat controllers | Pass | No fat controllers found |
| No fat models | Mostly pass | Model event validation is small |
| No god service | Pass | No god service found |
| No overengineering | Pass | Fulfilment ports are justified; do not add more without a use case |

---

## 5. Database ER diagram

### 5.1 Actual business tables

```mermaid
erDiagram
    USERS {
        bigint id PK
        string email UK
        string phone UK
        string status
        timestamp deleted_at
    }

    CUSTOMER_ADDRESSES {
        bigint id PK
        bigint user_id FK
        string label
        string city
        string postal_code
        boolean is_default
    }

    OTP_CHALLENGES {
        bigint id PK
        string identifier_type
        string identifier
        string purpose
        string code_hash
        timestamp expires_at
        tinyint attempts
        tinyint max_attempts
    }

    MICROGREENS {
        bigint id PK
        string name
        string slug UK
        boolean is_available
        smallint sort_order
    }

    SUBSCRIPTION_PLANS {
        bigint id PK
        string code UK
        string name
        bigint price_minor
        char currency
        decimal grams_per_delivery
        tinyint deliveries_per_cycle
        tinyint varieties_per_delivery
        tinyint billing_interval_months
        boolean is_active
    }

    SUBSCRIPTIONS {
        bigint id PK
        bigint user_id FK
        bigint subscription_plan_id FK
        string status
        string billing_mode
        timestamp started_at
        date next_cycle_due_on
    }

    SUBSCRIPTION_CYCLES {
        bigint id PK
        bigint subscription_id FK
        bigint subscription_plan_id FK
        bigint delivery_window_id FK
        string checkout_idempotency_key UK
        char checkout_request_hash
        int cycle_number
        string plan_name_snapshot
        bigint amount_minor
        char currency
        decimal grams_per_delivery
        tinyint deliveries_per_cycle
        tinyint varieties_per_delivery
        tinyint cycle_duration_days
        timestamp booking_at
        timestamp paid_at
        date period_start_on
        date period_end_on
        string status
    }

    SUBSCRIPTION_CYCLE_VARIETIES {
        bigint id PK
        bigint subscription_cycle_id FK
        bigint microgreen_id FK
        tinyint sort_order
        decimal grams_per_delivery
    }

    DELIVERY_SCHEDULE_RULES {
        bigint id PK
        tinyint booking_weekday
        time cutoff_time
        string cutoff_condition
        tinyint target_week_offset
        tinyint target_weekday
        boolean is_active
    }

    DELIVERY_WINDOWS {
        bigint id PK
        string code UK
        string name
        time start_time
        time end_time
        boolean is_active
    }

    DELIVERY_SLOTS {
        bigint id PK
        date delivery_date
        bigint delivery_window_id FK
        int capacity
        int reserved_count
    }

    DELIVERY_SLOT_RESERVATIONS {
        bigint id PK
        bigint subscription_cycle_id FK
        tinyint sequence_number
        bigint delivery_slot_id FK
        string status
        timestamp hold_expires_at
    }

    DELIVERIES {
        bigint id PK
        bigint subscription_cycle_id FK
        tinyint sequence_number
        bigint delivery_slot_reservation_id FK
        bigint assigned_microgreen_id FK
        decimal quantity_grams
        bigint customer_address_id FK
        json address_snapshot
        string status
        bigint assigned_to_user_id FK
        timestamp packed_at
        timestamp delivered_at
    }

    DELIVERY_ATTEMPTS {
        bigint id PK
        bigint delivery_id FK
        int attempt_number
        bigint delivery_slot_id FK
        string status
        string failure_reason
        bigint performed_by_user_id FK
        timestamp started_at
        timestamp completed_at
    }

    DELIVERY_CONFIRMATION_OTPS {
        bigint id PK
        bigint delivery_id FK
        bigint delivery_attempt_id FK
        int generation_number
        string recipient_email
        string code_hash
        tinyint attempts_count
        timestamp sent_at
        timestamp consumed_at
        timestamp invalidated_at
    }

    DELIVERY_AUDITS {
        bigint id PK
        bigint delivery_id FK
        bigint delivery_slot_reservation_id FK
        string actor_type
        bigint actor_user_id FK
        string event_type
        json old_values
        json new_values
        string reason
        timestamp created_at
    }

    USERS ||--o{ CUSTOMER_ADDRESSES : has
    USERS ||--o{ SUBSCRIPTIONS : owns
    USERS ||--o{ DELIVERIES : assigned_to
    USERS ||--o{ DELIVERY_ATTEMPTS : performed_by
    USERS ||--o{ DELIVERY_CONFIRMATION_OTPS : generated_by
    USERS ||--o{ DELIVERY_AUDITS : actor

    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTIONS : latest_plan
    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTION_CYCLES : cycle_plan
    SUBSCRIPTIONS ||--o{ SUBSCRIPTION_CYCLES : has

    SUBSCRIPTION_CYCLES ||--o{ SUBSCRIPTION_CYCLE_VARIETIES : selects
    MICROGREENS ||--o{ SUBSCRIPTION_CYCLE_VARIETIES : chosen

    DELIVERY_WINDOWS ||--o{ SUBSCRIPTION_CYCLES : window
    DELIVERY_WINDOWS ||--o{ DELIVERY_SLOTS : defines

    SUBSCRIPTION_CYCLES ||--o{ DELIVERY_SLOT_RESERVATIONS : reserves
    DELIVERY_SLOTS ||--o{ DELIVERY_SLOT_RESERVATIONS : held_in
    SUBSCRIPTION_CYCLE_VARIETIES ||--o| DELIVERY_SLOT_RESERVATIONS : sequence

    SUBSCRIPTION_CYCLES ||--o{ DELIVERIES : has
    DELIVERY_SLOT_RESERVATIONS ||--o| DELIVERIES : confirms
    MICROGREENS ||--o{ DELIVERIES : assigned
    CUSTOMER_ADDRESSES ||--o{ DELIVERIES : ship_to

    DELIVERIES ||--o{ DELIVERY_ATTEMPTS : attempts
    DELIVERY_SLOTS ||--o{ DELIVERY_ATTEMPTS : attempted_in
    DELIVERIES ||--o{ DELIVERY_CONFIRMATION_OTPS : otp
    DELIVERY_ATTEMPTS ||--o{ DELIVERY_CONFIRMATION_OTPS : attempt_otp
    DELIVERIES ||--o{ DELIVERY_AUDITS : audit
    DELIVERY_SLOT_RESERVATIONS ||--o{ DELIVERY_AUDITS : audit
```

### 5.2 Missing tables required by the approved documents

These are described in `docs/database/database-architecture.md` but have no migration:

| Table | Document reference | Status |
|---|---|---|
| `payment_transactions` | `docs/database/database-architecture.md:217-223` | Missing |
| `payment_webhook_events` | `docs/database/database-architecture.md:225-227` | Missing |
| `notification_preferences` | `docs/database/database-architecture.md:231-233` | Missing |
| `notification_outbox` | `docs/database/database-architecture.md:235-237` | Missing |
| `cultivation_batches` | `docs/database/database-architecture.md:205-207` | Missing |
| `delivery_items` | `docs/database/database-architecture.md:209-213` | Missing; may be obsolete under the one-microgreen-per-delivery rule |

### 5.3 Schema drift between documents and migrations

| Area | Document | Actual migration |
|---|---|---|
| Delivery contents | Four varieties per delivery; `delivery_items` | One `assigned_microgreen_id` and one `quantity_grams`; no `delivery_items` |
| Delivery slot reference | `delivery_slot_id` on deliveries | `delivery_slot_reservation_id` on deliveries |
| Delivery hold expiry | `reservation_expires_at` on deliveries | `hold_expires_at` on reservations |
| Delivery timestamps | `arrived_at`, `harvested_at`, `delivery_notes` | Not present |
| Delivery statuses | `pending_payment`, `preparing`, `arrived`, `harvested`, `failed`, `cancelled` | `pending_scheduling`, `scheduled`, `packed`, `out_for_delivery`, `rescheduling_required`, `delivered` |
| Plan billing interval | Plans do not store an interval | `billing_interval_months` exists and is exposed |
| Audit immutability | Audit records immutable | No update/delete protection |

### 5.4 Database strengths

- Money uses integer minor units (`subscription_plans` migration:16, `subscription_cycles` migration:29).
- Weights use `DECIMAL(8,2)` (`subscription_plans` migration:18, `subscription_cycles` migration:31, `deliveries` migration:26).
- Timestamps are intended UTC (`backend/AGENTS.md:46`, `backend/config/app.php:68`).
- Business timezone is explicit (`backend/config/business.php:4`).
- Foreign keys protect history with RESTRICT.
- Composite foreign keys protect cycle/sequence/variety consistency.
- Checkout key/hash pairing is database-enforced.
- Slot capacity is database-enforced.
- Delivery sequence and quantity are database-enforced.
- Failure reason is database-enforced for failed attempts.
- Delivery OTP attempt count is database-enforced.

### 5.5 Database weaknesses

- No payment or notification tables.
- No `delivery_items` or `cultivation_batches` if still required.
- Status columns are unconstrained strings in subscriptions and cycles.
- `delivery_confirmation_otps` has no expiry column.
- Audit rows can be updated or deleted.
- No unique default-address constraint per user.
- No unique active OTP challenge constraint.
- Reservation `created_at`/`updated_at` are not populated by the store.
- `delivery_schedule_rules.booking_weekday` and `cutoff_condition` have no CHECK constraints.
- `delivery_windows` does not enforce `start_time < end_time`.
- `deliveries.quantity_grams` is not linked to cycle grams.
- `subscription_cycle_varieties.grams_per_delivery` is not linked to cycle grams.
- No index on `subscription_cycles.paid_at`, `period_start_on`, or `period_end_on`.
- Migrations require MySQL and throw on other drivers (see section 11).

---

## 6. API inventory

### 6.1 Implemented endpoints

| Method | Path | Auth | Validation | Response | Notes |
|---|---|---|---|---|---|
| GET | `/api/v1/health` | Public | None | Flat JSON | Intentional flat response (`backend/AGENTS.md:31`) |
| GET | `/api/v1/catalog/microgreens` | Public | None | Resource collection | Available only, sorted |
| GET | `/api/v1/catalog/subscription-plans` | Public | None | Resource collection | Active only, sorted |
| POST | `/api/v1/auth/otp/request` | Public | `RequestOtpRequest` | `202` message | Throttled per email/IP |
| POST | `/api/v1/auth/otp/verify` | Public | `VerifyOtpRequest` | `UserResource` | Requires stateful session |
| POST | `/api/v1/auth/logout` | Sanctum | None | `204` | Invalidates session |
| GET | `/api/v1/auth/me` | Sanctum | None | `UserResource` | Loads roles |
| GET | `/api/v1/customer/addresses` | Sanctum | None | Resource collection | Scoped to user |
| POST | `/api/v1/customer/addresses` | Sanctum | `StoreCustomerAddressRequest` | `201` resource | First address becomes default |
| PATCH | `/api/v1/customer/addresses/{address}` | Sanctum | `UpdateCustomerAddressRequest` | Resource | Policy-authorized |

### 6.2 API design assessment

Strengths:

- Versioned under `/api/v1`.
- Form Requests used for auth and address input.
- API Resources used for output.
- Sanctum session authentication.
- Explicit CORS origins with credentials (`backend/config/cors.php:8-28`).
- CSRF protection through stateful middleware (`backend/bootstrap/app.php:15-17`).
- OTP endpoints throttled.
- Address ownership enforced.
- Validation errors use Laravel's standard 422 JSON.

Weaknesses:

- No subscription, cycle, checkout, availability, payment, delivery, or admin endpoints.
- No OpenAPI specification.
- No pagination on list endpoints.
- No stable machine-readable error codes.
- Generic Fulfilment exceptions would become HTTP 500 if exposed.
- No rate limits on future payment or checkout endpoints.
- No idempotency header or request contract.
- No request IDs or correlation IDs.
- Endpoint names differ from the API document:
  - Actual `/auth/otp/request` and `/auth/otp/verify` (`routes/api.php:22-28`).
  - Documented `/auth/send-otp` and `/auth/verify-otp` (`docs/api/api-conventions.md:59-60`).
- Health response is flat while business resources use `data` envelopes. This is intentional but must be documented.

### 6.3 Missing endpoints required for the customer journey

| Area | Missing endpoints |
|---|---|
| Scheduling | `GET /delivery-windows`, `GET /delivery-availability` |
| Subscription | `POST /subscriptions`, `GET /subscriptions`, `GET /subscriptions/{id}`, `POST /subscriptions/{id}/cycles` |
| Cycle | `GET /subscription-cycles/{id}`, `POST /subscription-cycles/{id}/renewal` |
| Checkout | Create checkout, get checkout status, cancel checkout |
| Payment | `POST /payments/razorpay/orders`, `POST /payments/razorpay/verify`, `GET /payments/{id}` |
| Webhook | `POST /webhooks/razorpay` |
| Delivery | `GET /deliveries`, `GET /deliveries/{id}`, `PATCH /deliveries/{id}/slot` |
| Address | `DELETE /customer/addresses/{id}` |
| Admin | Customers, plans, microgreens, slots, deliveries, assignments, payments, refunds, notifications, roles, settings |
| Admin auth | Admin login/authorization flow |

### 6.4 Missing endpoints required for operations

- Slot generation and capacity management.
- Delivery assignment and reassignment.
- Packing and dispatch transitions.
- Delivery OTP generation and verification.
- Failed delivery recording.
- Rescheduling.
- Admin corrections with audit.
- Payment and webhook inspection.
- Refund initiation and approval.
- Notification history and retry.
- Audit search.

---

## 7. DDD and Clean Architecture assessment

### 7.1 Scorecard

| Principle | Status | Evidence |
|---|---|---|
| Domain layer owns business rules | Partial | Some model validation; most rules absent or only in docs |
| Application layer coordinates use cases | Partial | Identity and Fulfilment have handlers; Subscription and Scheduling do not |
| Infrastructure implements persistence/external integrations | Partial | Eloquent models are in Infrastructure; Application imports them |
| HTTP controllers remain thin | Pass | Controllers are small |
| Dependency inversion is followed | Partial | Fulfilment ports are good; Identity/Catalog bypass |
| Interfaces exist only where meaningful | Pass | Fulfilment ports are justified |
| Business rules are not duplicated | Fail | Docs, frontend, seeders, and tests disagree on delivery composition |
| Cross-domain communication is explicit | Partial | Fulfilment port is explicit, but the adapter reads other domains’ tables |
| Transaction ownership is clear | Partial | Reservation owns a transaction; audit requires caller transaction but cannot enforce it |
| No circular dependencies | Pass | None found |
| No fat controllers | Pass | None found |
| No fat models | Pass | None found |
| No god services | Pass | None found |
| No overengineering | Pass | Existing ports are justified; avoid adding more |

### 7.2 Verified architectural violations

1. **Identity Application imports Laravel and Eloquent.**

   Files:
   - `backend/app/Domain/Identity/Application/RequestOtp.php:7-9`
   - `backend/app/Domain/Identity/Application/VerifyOtp.php:8-12`
   - `backend/app/Domain/Identity/Application/SaveCustomerAddress.php:7`

   Impact: application logic cannot be tested without the framework. This contradicts `backend/AGENTS.md:19-24`.

   Recommendation: refactor only when touching Identity. Introduce ports for OTP delivery and user/address persistence. Do not rewrite the working flow.

2. **User model is outside the Identity domain.**

   File: `backend/app/Models/User.php:1-19`.

   Impact: inconsistent ownership and a second model root.

   Recommendation: move to Identity Infrastructure in a dedicated refactor, or document it as shared.

3. **Catalog controllers query Eloquent directly.**

   Files:
   - `backend/app/Http/Controllers/Api/V1/Catalog/MicrogreenController.php:14-18`
   - `backend/app/Http/Controllers/Api/V1/Catalog/SubscriptionPlanController.php:14-18`

   Impact: acceptable for simple reads; problematic when pricing/availability/admin rules grow.

   Recommendation: add a Catalog query service only when needed.

4. **Fulfilment adapter reads Subscription and Scheduling tables directly.**

   File: `backend/app/Domain/Fulfilment/Infrastructure/Persistence/Eloquent/EloquentDeliverySlotReservationStore.php:19-40`, `:49-57`, `:59-84`.

   Impact: table-shape coupling across domains.

   Recommendation: keep it as an explicit transaction adapter or move cross-domain reads behind Subscription/Scheduling application ports. Do not duplicate reservation logic.

5. **No Subscription or Scheduling application layer.**

   Evidence: only Infrastructure models exist under those domains.

   Impact: core lifecycle rules have no code home.

   Recommendation: add application handlers for checkout, renewal, activation, completion, and schedule calculation.

6. **Generic business exceptions.**

   File: `backend/app/Domain/Fulfilment/Application/ReserveDeliverySlots.php:47-93`, `:146-177`.

   Impact: once exposed, business conflicts become HTTP 500.

   Recommendation: add domain/application exceptions and one HTTP mapper.

### 7.3 What not to change

- Do not rewrite the working OTP flow.
- Do not add repositories to Catalog or Scheduling without a real use case.
- Do not move all models at once.
- Do not introduce microservices.
- Do not add a second admin framework.
- Do not replace Eloquent with a custom ORM.

---

## 8. Business-rule compliance matrix

### 8.1 Subscription rules

| Requirement | Status | Evidence | Gap |
|---|---|---|---|
| Fixed 30-day billing cycle | Partial | `subscription_cycles.cycle_duration_days` default 30 (`subscription_cycles` migration:34) | No creation/activation service; no invariant enforcement |
| Successful payment date determines cycle start | Missing | `paid_at`, `period_start_on` columns exist (`subscription_cycles` migration:36-38) | No payment verification or date derivation |
| Cycle end = start + 29 days | Missing | `period_end_on` column exists | No logic |
| Next cycle due = start + 30 days | Missing | `next_cycle_due_on` column exists (`subscriptions` migration:18) | No logic |
| Four deliveries per cycle | Partial | Unique `(cycle, sequence)`; reservation expects sequences 1–4 (`ReserveDeliverySlots.php:68-72`) | No delivery creation service |
| Customer selects four distinct varieties | Partial | Unique constraints (`subscription_cycle_varieties` migration:19-20) | No selection API or use case |
| One microgreen per delivery with full plan quantity | Partial | `deliveries.assigned_microgreen_id` and `quantity_grams` (`deliveries` migration:25-26) | Conflicts with docs; no creation/validation service |
| Variety grams sum equals plan grams | Missing | No validation | No invariant; tests use `12.50` while deliveries use plan grams |
| Renewal only after four deliveries complete | Missing | No code | No gate |
| Early renewal allowed after completion | Missing | No code | No flow |
| Unused days not carried forward | Missing | No code | No flow |
| New cycle starts from its own payment date | Missing | No code | No flow |
| No calendar-month addition | Partial | `cycle_duration_days` exists | No date logic |
| Overlapping nominal periods allowed | Verified schema | No exclusion constraint; test exists | Application must not block overlap |
| Plan snapshots preserved | Partial | `plan_name_snapshot`, amount, grams (`subscription_cycles` migration:28-33) | No creation service |
| Cycle status lifecycle | Partial | Status column exists (`subscription_cycles` migration:39) | No transitions or constraints |
| Subscription status lifecycle | Partial | Status column exists (`subscriptions` migration:15) | No transitions or constraints |

### 8.2 Delivery scheduling rules

| Requirement | Status | Evidence | Gap |
|---|---|---|---|
| Four delivery dates: day 1, 8, 15, 22 | Partial | Seven-day spacing validation (`ReserveDeliverySlots.php:166-177`) | No first-date calculator |
| Exactly seven days between deliveries | Verified | `ReserveDeliverySlots.php:166-177` | Good |
| Customer selects available slots | Partial | Reservation accepts slot IDs | No availability API or slot generation |
| Delivery windows must be active | Partial | Cycle window checked (`ReserveDeliverySlots.php:82-84`) | Slot window not independently checked |
| Monday before noon → next Monday | Missing | Seeder rule exists (`DeliveryScheduleRuleSeeder.php:15`) | No evaluator |
| Monday after noon → next Wednesday | Missing | Seeder rule exists (`:16`) | No evaluator |
| Tuesday any time → next Wednesday | Missing | Seeder rule exists (`:17`) | No evaluator |
| Wednesday any time → next Friday | Missing | Seeder rule exists (`:18`) | No evaluator |
| Thursday any time → next Friday | Missing | Seeder rule exists (`:19`) | No evaluator |
| Friday before noon → next Friday | Missing | Seeder rule exists (`:20`) | No evaluator |
| Friday after noon → unspecified | Verified inactive | Seeder rule inactive (`:21`) | No rejection service |
| Saturday any time → next Saturday | Missing | Seeder rule exists (`:22`) | No evaluator |
| Sunday any time → next Sunday | Missing | Seeder rule exists (`:23`) | No evaluator |
| Exact noon provisional after-cutoff | Partial | Seeder uses `before` and `at_or_after` at 12:00 (`:15-16`, `:20-21`) | No evaluator; owner confirmation pending |
| Booking timestamp is server-generated | Partial | `booking_at` column exists | No creation service |
| Persist calculated dates | Partial | Slots/reservations persist dates | No calculation service |
| Do not recalculate existing deliveries | Partial | Persisted slots | No delivery service |

### 8.3 Quantity rules

| Requirement | Status | Evidence | Gap |
|---|---|---|---|
| Basics 50 g per delivery | Verified seed | `SubscriptionPlanSeeder.php:19` | No delivery quantity validation |
| Health 100 g per delivery | Verified seed | `SubscriptionPlanSeeder.php:32` | No delivery quantity validation |
| Personalized 200 g per delivery | Verified seed | `SubscriptionPlanSeeder.php:45` | No delivery quantity validation |
| Delivery quantity equals plan quantity | Partial | `deliveries.quantity_grams` exists | No invariant |
| Four varieties selected | Partial | Schema | No selection service |
| Full plan quantity per delivery under one-microgreen rule | Partial | `quantity_grams` | No creation/validation; docs conflict |

### 8.4 Reservation and payment-race rules

| Requirement | Status | Evidence | Gap |
|---|---|---|---|
| Reserve four slots atomically | Partial | `ReserveDeliverySlots.php:38-140` | Uncommitted and unexposed |
| Checkout hold 15 minutes | Partial | Hardcoded 15 (`ReserveDeliverySlots.php:13`) | Not configurable; docs still list open |
| Unpaid reservations expire | Missing | No worker/command | No release |
| No partial reservations | Verified by transaction design | `ReserveDeliverySlots.php:38-140`; rollback tests exist | No separate-connection concurrency test |
| Capacity never overbooked | Partial | Row locks + CHECK (`delivery_slots` migration:31-37) | No concurrency test |
| Late payment re-reserves original slots | Missing | No code | No recovery |
| If any original slot unavailable, reserve none | Missing | No code | No recovery |
| Cycle status `payment_received_pending_scheduling` | Missing | Status column can hold it | No workflow |
| Admin schedules replacement slots atomically | Missing | No admin code | No flow |
| Payment success activates deliveries exactly once | Missing | No payment/delivery code | No flow |

### 8.5 Fulfilment rules

| Requirement | Status | Evidence | Gap |
|---|---|---|---|
| Customer-specific produce allocation | Partial | `deliveries.assigned_microgreen_id` | No allocation service |
| Admin can modify assignment until Packed | Missing | `packed_at` column exists | No admin service/policy |
| Assignment locked after Packed | Missing | No code | No enforcement |
| Successful delivery requires email OTP | Partial | `delivery_confirmation_otps` table | No service/API |
| Maximum five incorrect OTP attempts | Partial | CHECK 0–5 (`delivery_confirmation_otps` migration:67-68) | No verification service |
| Failed deliveries require failure reason | Verified DB | `delivery_attempts` migration:70-71 | No application service |
| Audit records immutable | Partial | Recorder exists | No DB/app immutability enforcement |
| Delivery history | Partial | Tables exist | No API |

### 8.6 Payment rules

| Requirement | Status | Evidence | Gap |
|---|---|---|---|
| Razorpay Orders | Missing | No code/config | P0 |
| Backend signature verification | Missing | No code | P0 |
| Webhook signature verification | Missing | No code | P0 |
| Idempotent order creation | Missing | No payment table | P0 |
| Unique webhook event ID | Missing | No webhook table | P0 |
| Duplicate webhook harmless | Missing | No processing | P0 |
| Amount/currency reconciliation | Missing | No code | P0 |
| Payment status transitions | Missing | No code | P0 |
| Refunds | Missing | No code | P1 |
| Reconciliation | Missing | No code | P1 |
| Manual billing, no mandate | Verified design | `billing_mode` default manual (`subscriptions` migration:16) | No enforcement |

### 8.7 Notification rules

| Requirement | Status | Evidence | Gap |
|---|---|---|---|
| Email notifications | Partial | Auth OTP mail only | No domain/outbox |
| WhatsApp integration | Missing | No code | P1 |
| Templates | Missing | No code | P1 |
| Queue processing | Missing | No jobs | P1 |
| Retry handling | Missing | No code | P1 |
| Notification history | Missing | No tables | P1 |
| Preferences/opt-in | Missing | No tables | P1 |

---

## 9. Payment and concurrency risk assessment

### 9.1 What is proven

- Reservation creation wraps all reads and writes in one database transaction (`ReserveDeliverySlots.php:38-140`).
- Cycle row is locked before reservation checks (`:44`).
- Subscription owner row is locked (`:50`).
- Slots are locked in ascending ID order (`EloquentDeliverySlotReservationStore.php:59-84`).
- Capacity is checked after locking (`ReserveDeliverySlots.php:91-93`).
- Reserved count is incremented while the row is locked (`:106-108`).
- Four reservations and four audit events are created in the same transaction (`:110-137`).
- Exceptions roll back the transaction.
- Tests cover rollback on audit failure and database constraint failure (`ReserveDeliverySlotsTest.php:298-359`).

### 9.2 What is not proven

- No separate-connection concurrency test exists.
- No test proves two simultaneous requests for the last slot produce exactly one success.
- No test proves two simultaneous checkouts for the same cycle cannot both reserve.
- No test proves duplicate checkout keys are idempotent.
- No test proves duplicate webhooks are harmless.
- No test proves expiry worker and payment verification cannot both release and confirm.
- No test proves lock ordering cannot deadlock across reservation, payment, and expiry.
- No test proves capacity release restores exactly the held amount.

### 9.3 Race scenarios

| Scenario | Current behaviour | Risk |
|---|---|---|
| Two customers reserve the last slot | Row locks serialize; second sees full and fails | Likely safe by design; unproven |
| Same cycle, two checkout requests | Cycle lock + existing reservation count serializes | Likely safe; unproven |
| Two different cycles for same subscription | Both can reserve; no subscription-level gate | P1 |
| Duplicate payment verification | No code | P0 |
| Duplicate webhook | No code | P0 |
| Payment succeeds after hold expiry | No code | P0 |
| Expiry worker releases while payment verifies | No code | P0 |
| Order creation retried | No code | P0 |
| Payment amount mismatch | No code | P0 |
| Capacity increment then failure | Transaction rollback | Tested |
| Capacity release after expiry | No code | P0 |
| Deadlock between reservation and payment | Lock orders differ | P1/P2 |
| Admin reschedules while customer checks out | No admin code | P1 |

### 9.4 Required concurrency tests

Use separate database connections and real concurrent processes. Do not simulate concurrency inside one PHP process.

1. **Last-slot race**
   - Two connections reserve the same last-capacity slot.
   - Assert one succeeds, one fails.
   - Assert `reserved_count == capacity`.

2. **Same-cycle duplicate checkout**
   - Two connections attempt to reserve the same cycle.
   - Assert one reservation set exists.
   - Assert four reservations, not eight.

3. **Duplicate checkout key**
   - Two requests with the same key and hash.
   - Assert one cycle and one reservation set.
   - Assert same response.

4. **Duplicate checkout key with different hash**
   - Assert HTTP 409 and no mutation.

5. **Duplicate payment verification**
   - Two identical verification requests.
   - Assert one activation, four deliveries, one payment captured.

6. **Duplicate webhook**
   - Two identical provider events.
   - Assert one event row and one state transition.

7. **Expiry vs payment**
   - Expiry worker releases while verification confirms.
   - Assert no slot is double-released and no delivery is activated against an expired hold.

8. **Late payment recovery**
   - Hold expired and capacity sold.
   - Assert all-or-none re-reservation and `payment_received_pending_scheduling`.

9. **Deadlock order**
   - Run reservation and payment verification concurrently.
   - Assert no deadlock; if a deadlock occurs, assert retry policy handles it.

10. **Capacity release**
    - Reserve four, expire four.
    - Assert `reserved_count` returns to the original value.

### 9.5 Recommended transaction and lock order

Pick one order and use it everywhere. The current code uses cycle → subscription → slots. The database document recommends subscription → cycle → payment → slots (`docs/database/database-architecture.md:321`).

Recommended target order:

1. Lock `users` when creating the first subscription.
2. Lock `subscriptions`.
3. Lock `subscription_cycles`.
4. Lock `payment_transactions`.
5. Lock `delivery_slots` in ascending `id`.
6. Write reservations, deliveries, audits, and payment state.
7. Commit.
8. Call Razorpay outside the transaction.

If the project keeps the current cycle-first order, document it as the single order for reservation, payment, expiry, and admin flows. Do not mix orders.

### 9.6 Payment activation requirements

- Verify the checkout signature on the backend.
- Verify webhook signatures against the raw body.
- Reconcile provider order, payment, amount, currency, and cycle.
- Activate the cycle exactly once.
- Create four deliveries exactly once.
- Set `paid_at`, `period_start_on`, `period_end_on`, and `next_cycle_due_on`.
- Release holds on failure or expiry.
- Recover late payments as specified.
- Never hold database locks during Razorpay HTTP calls.

---

## 10. Security assessment

### 10.1 Controls

| Control | Status | Evidence |
|---|---|---|
| OTP hashed at rest | Pass | `RequestOtp.php:44`; `OtpChallenge.php:16` |
| OTP expiry | Pass | `RequestOtp.php:30`; `VerifyOtp.php:32` |
| OTP attempt limit | Pass | `RequestOtp.php:47`; `VerifyOtp.php:37` |
| OTP single use | Pass | `VerifyOtp.php:54` |
| OTP rate limits | Pass | `AppServiceProvider.php:30-47` |
| Account enumeration resistance | Pass | `AuthController.php:22-24` |
| Session fixation protection | Pass | `AuthController.php:42-43` |
| Logout invalidation | Pass | `AuthController.php:50-56` |
| Sanctum stateful auth | Pass | `bootstrap/app.php:15-17`; `config/sanctum.php:21-26` |
| CSRF protection | Pass | Stateful middleware; `config/sanctum.php:81-85` |
| CORS explicit origins | Pass | `config/cors.php:8-28` |
| Address ownership | Pass | `CustomerAddressPolicy.php:10-18` |
| Admin authorization | Missing | No admin routes/policies |
| Subscription/cycle authorization | Missing | No routes/policies |
| Payment authorization | Missing | No routes/policies |
| Delivery authorization | Missing | No routes/policies |
| Webhook signature verification | Missing | No code |
| Payment signature verification | Missing | No code |
| Idempotency | Missing | No payment table |
| Mass assignment protection | Partial | Models use Fillable; `User` includes sensitive fields (`User.php:17`) |
| SQL injection resistance | Pass | Query builder bindings; no raw user SQL found |
| Sensitive logging | Partial | No OTP logging found; local mail driver can log OTP (`backend/.env.example:47`) |
| Audit immutability | Partial | No update/delete protection |
| Secrets in environment | Pass | No hardcoded provider secrets found |
| HTTPS enforcement | Partial | Deployment concern; local Nginx is HTTP only (`infrastructure/nginx/default.conf:1-21`) |
| Security headers | Missing | No Nginx headers configured |
| Rate limits on payment/checkout | Missing | No endpoints |
| Request IDs/correlation | Missing | No middleware |
| Error reporting | Partial | Default Laravel; no Sentry/monitoring |
| Backups | Documented only | `docs/deployment/deployment-guide.md:60-65` |
| Queue reliability | Missing | No jobs/worker |
| Scheduler reliability | Missing | No schedule |

### 10.2 Security findings

1. **P0 — No payment signature verification.**
   - Evidence: no payment code.
   - Impact: cannot trust payment success.
   - Fix: backend verification of Razorpay checkout signature and webhook signature.

2. **P0 — No webhook replay protection.**
   - Evidence: no `payment_webhook_events` table or unique event ID.
   - Impact: duplicate or forged events can change state.
   - Fix: persist unique `(provider, provider_event_id)` before processing.

3. **P0 — No admin authorization.**
   - Evidence: no admin routes, permissions, or policies. Roles exist but permissions are not seeded (`RolePermissionSeeder.php:12-19`).
   - Impact: future admin APIs would be unprotected or ad hoc.
   - Fix: define permissions, policies, middleware, and tests before admin APIs.

4. **P1 — Only address authorization exists.**
   - Evidence: `AppServiceProvider.php:28` registers only `CustomerAddressPolicy`.
   - Impact: future customer/admin resources have no authorization baseline.
   - Fix: add policies for subscriptions, cycles, deliveries, payments, and audits.

5. **P1 — Audit immutability not enforced.**
   - Evidence: `delivery_audits` migration:20-58; `DeliveryAudit.php:18-34`.
   - Impact: audit history can be changed.
   - Fix: database trigger/restricted privileges and app policy.

6. **P2 — `User` fillable includes sensitive fields.**
   - Evidence: `User.php:17` includes `password`, `email_verified_at`, and `status`.
   - Impact: future mass-assignment mistakes can change account status or verification.
   - Fix: keep sensitive fields out of Fillable; set them explicitly in use cases.

7. **P2 — OTP challenge consumed before account validation.**
   - Evidence: `VerifyOtp.php:54` before `:56-103`.
   - Impact: user loses OTP on recoverable validation errors.
   - Fix: validate first, consume last.

8. **P2 — OTP request race.**
   - Evidence: `RequestOtp.php:18-27`, `:32-51`; no unique active challenge.
   - Impact: multiple active OTPs.
   - Fix: lock per identifier or add a unique active-challenge strategy.

9. **P2 — Delivery OTP has no expiry.**
   - Evidence: `delivery_confirmation_otps` migration:20-32 has `sent_at`, `consumed_at`, `invalidated_at`, no `expires_at`.
   - Impact: old OTPs remain valid until invalidated.
   - Fix: add expiry and verification service.

10. **P2 — Local mail driver can log OTP.**
    - Evidence: `backend/.env.example:47` sets `MAIL_MAILER=log`.
    - Impact: OTP appears in logs in local/staging if misconfigured.
    - Fix: use a real mail transport outside local; never log OTP in production.

11. **P2 — No security headers or TLS in local Nginx.**
    - Evidence: `infrastructure/nginx/default.conf:1-21`.
    - Impact: production must add TLS, HSTS, CSP, and related headers.
    - Fix: production Nginx/edge configuration.

12. **P2 — No rate limits on future payment endpoints.**
    - Evidence: only OTP routes have throttles (`routes/api.php:22-28`).
    - Impact: order-creation abuse.
    - Fix: add per-user/IP throttles and idempotency.

13. **P2 — No request IDs or structured audit for admin actions.**
    - Evidence: no middleware; only delivery audit table.
    - Impact: incident investigation is harder.
    - Fix: request IDs, structured logs, admin audit events.

14. **P3 — No backup implementation in code.**
    - Evidence: deployment document only.
    - Impact: operational risk.
    - Fix: automated encrypted backups and restore drills.

---

## 11. Testing gaps

### 11.1 Existing coverage

The repository contains feature tests for:

- Catalog models and public APIs.
- Seeder idempotency and expected values.
- Identity OTP request/verify, expiry, attempts, cooldown, single use, duplicate phone, soft-deleted account, profile, logout.
- Customer address ownership and default handling.
- Scheduling windows, rules, slots, capacity checks, and CHECK constraints.
- Subscription models, cycle snapshots, checkout key/hash constraints, overlapping periods.
- Fulfilment schema columns, foreign keys, composite constraints, status checks, failure reasons, OTP attempts.
- Delivery audit recorder validation and transaction participation.
- Reservation creation, capacity, spacing, rollback, ownership, window, variety sequences, and audit events.
- Health endpoint.
- Schema compatibility and migration rollback.

This is a strong schema and foundation test suite.

### 11.2 Missing tests

| Area | Missing scenario |
|---|---|
| Payment | Order creation, signature verification, webhook verification, duplicate webhook, amount mismatch, currency mismatch |
| Payment | Idempotent order creation, retry, failed payment, refund |
| Payment | Late payment after hold expiry |
| Concurrency | Last-slot race on separate connections |
| Concurrency | Same-cycle duplicate checkout |
| Concurrency | Expiry vs payment verification |
| Concurrency | Capacity release |
| Concurrency | Deadlock order |
| Checkout | Create subscription/cycle, four varieties, address, window, idempotency key/hash |
| Checkout | Same key same hash, same key different hash, different owner |
| Scheduling | Every weekday/cutoff branch, exact noon, Friday after noon rejection |
| Scheduling | Timezone/week/month/year boundaries |
| Scheduling | Slot generation and availability |
| Subscription | Grams invariant, renewal gate, cycle completion, activation, cancellation |
| Fulfilment | Delivery creation after payment |
| Fulfilment | Assignment until Packed, lock after Packed |
| Fulfilment | Delivery OTP generation, expiry, max attempts, invalidation |
| Fulfilment | Failure reason service, rescheduling, admin correction |
| Fulfilment | Audit immutability (update/delete rejected) |
| Identity | Bengaluru serviceability, address delete, OTP race, phone edge cases |
| Security | Admin permissions, policy coverage, mass assignment, CORS/CSRF |
| API | Error contract, status codes, pagination, rate limits |
| Operations | Scheduler command, queue job retry, notification outbox |

### 11.3 Test infrastructure issues

- Tests require MySQL `nirmal_greens_test` (`phpunit.xml:26-29`).
- `TestCase.php:24-28` refuses to run against any other database. This is a good safety guard.
- Several migrations throw on non-MySQL drivers:
  - `delivery_slots` migration:12-18
  - `subscription_cycles` migration:12-18
  - `delivery_slot_reservations` migration:12-18
  - `deliveries` migration:12-18
  - `delivery_attempts` migration:12-18
  - `delivery_confirmation_otps` migration:12-18
  - `delivery_audits` migration:12-18
  - `add_fulfilment_schema_integrity_constraints.php:19-25`
- This prevents SQLite test runs. It is acceptable if MySQL is the only target, but it reduces portability.
- No CI pipeline exists.
- No static analysis (PHPStan/Psalm) configuration exists.
- No code coverage threshold exists.
- Some fulfilment tests insert rows directly with `DB::table()` and disable foreign key checks (`DeliveryTest.php:329-345`). This is acceptable for constraint testing but shows the missing domain models.

### 11.4 Concurrency test design

Use two or more separate PHP processes, each with its own database connection. Do not use a single process with nested transactions.

Suggested pattern:

1. Seed a slot with capacity 1.
2. Start two workers that both call the reservation use case.
3. Synchronize start with a file lock or barrier.
4. Assert exactly one success and one business failure.
5. Assert `reserved_count = 1`, one reservation row, and no partial audit rows.
6. Clean up the test database.

For payment/expiry races, use a controllable clock and a barrier. Do not sleep.

---

## 12. Technical debt

| Debt | Evidence | Impact | Priority |
|---|---|---|---|
| Core delivery composition conflict | Actual deliveries: one microgreen; docs: four varieties; tests: mixed grams | Wrong product model and rework risk | P0 |
| No payment domain | `Billing/.gitkeep`; no payment tables/routes | Cannot sell | P0 |
| No checkout/subscription application layer | Subscription domain has models only | Cannot create cycles | P0 |
| No expiry worker | No schedule/command | Capacity leaks; payment race | P0 |
| No delivery operations | Fulfilment has schema and reservation only | Cannot fulfil orders | P1 |
| No admin APIs | Only customer routes | No operations | P0 |
| Authorization only for addresses | One policy registered | Security gap | P0 |
| Identity application framework coupling | `RequestOtp`, `VerifyOtp`, `SaveCustomerAddress` | Hard to test/reuse | P1 |
| Fulfilment cross-domain raw DB reads | `EloquentDeliverySlotReservationStore` | Coupling and hidden invariants | P1 |
| Generic business exceptions | `ReserveDeliverySlots` | HTTP 500 for business conflicts | P1 |
| Audit immutability not enforced | `delivery_audits` | History can change | P1 |
| No payment/notification tables | Migrations absent | Missing functionality | P0/P1 |
| Status columns unconstrained | Subscriptions/cycles | Invalid states | P2 |
| Plan billing interval conflict | Migration/resource/docs | Client confusion | P2 |
| No delivery OTP expiry | OTP migration | Security | P2 |
| No default-address uniqueness | Address migration | Data integrity | P2 |
| No OTP active uniqueness | OTP migration | Duplicate challenges | P2 |
| Reservation timestamps not set | Store insert | Audit/ops quality | P2 |
| MySQL-only migrations | Multiple migrations | Portability | P2 |
| No CI | No `.github` | Regression risk | P2 |
| No static analysis | No PHPStan/Psalm config | Type/quality risk | P2 |
| No OpenAPI | No `docs/api/openapi.yaml` | Contract drift | P2 |
| Stale backend README | `backend/README.md:93`, `:105` | Misleading onboarding | P3 |
| Empty Billing/Notification dirs | `.gitkeep` | False sense of completeness | P3 |
| No pagination/cache | Catalog controllers | Future scale | P3 |
| No request IDs | No middleware | Observability | P2 |
| No queue worker/scheduler in Compose | `docker-compose.yml` | Ops gap | P2 |
| No security headers/TLS locally | Nginx config | Production hardening | P2 |

---

## 13. Missing functionality

### 13.1 Customer journey

| Step | Current state | Missing |
|---|---|---|
| Homepage | Static PHP page; no API integration | Real product/plan data |
| Product discovery | Catalog API exists | Frontend integration |
| Plan selection | Plan API exists | Selection and checkout |
| Authentication | OTP API exists | Frontend integration |
| Address | Address API exists | Frontend form and serviceability |
| Variety selection | Schema only | API and UI |
| Delivery window | Windows seeded | API and UI |
| Availability | Slots schema only | Availability API and UI |
| Checkout | None | Cycle creation, idempotency, reservation |
| Payment | None | Razorpay order, verification, webhook |
| Confirmation | None | Success/failure/status screen |
| Delivery tracking | None | Delivery API |
| Renewal | None | Renewal flow |
| Support/account | None | Account, order history, subscription management |

### 13.2 Admin and operations

| Area | Missing |
|---|---|
| Admin app | React application under `admin/` |
| Admin auth | Admin login/authorization |
| Customers | List, view, edit, block |
| Catalog | Microgreen and plan management |
| Scheduling | Rule management, slot generation, capacity |
| Subscriptions | View, activate, pause, cancel |
| Cycles | View, reschedule, correct |
| Deliveries | Assign, pack, dispatch, fail, reschedule |
| Delivery OTP | Generate, resend, invalidate |
| Payments | View, reconcile, refund |
| Webhooks | View, replay safely, inspect errors |
| Notifications | Templates, outbox, retry, history |
| Roles/permissions | Permissions and admin policies |
| Audit | Search delivery/admin/payment audit |
| Reports | Revenue, deliveries, capacity, failures |

### 13.3 Platform

| Area | Missing |
|---|---|
| Queue worker | No worker service |
| Scheduler | No scheduler service |
| CI | No pipeline |
| OpenAPI | No contract |
| Monitoring | No Sentry/metrics |
| Backups | Documented only |
| Security headers | No Nginx headers |
| Rate limits | Only OTP |
| Request IDs | No middleware |
| Retention jobs | No cleanup |

---

## 14. Recommended target architecture

### 14.1 Target flow

```mermaid
flowchart TB
    Storefront[PHP storefront]
    Admin[React admin]
    API[Laravel API]
    HTTP[Thin HTTP layer]
    App[Application use cases]
    Domain[Domain services and invariants]
    Infra[Infrastructure adapters]
    DB[(MySQL)]
    Redis[(Redis)]
    Queue[Queue workers]
    Razorpay[Razorpay]
    Mail[Email provider]
    WhatsApp[WhatsApp Cloud API]

    Storefront --> API
    Admin --> API
    API --> HTTP
    HTTP --> App
    App --> Domain
    App --> Infra
    Infra --> DB
    Infra --> Redis
    Redis --> Queue
    Infra --> Razorpay
    Queue --> Mail
    Queue --> WhatsApp
```

### 14.2 Layer responsibilities

| Layer | Responsibility |
|---|---|
| HTTP | Routing, Form Requests, Resources, policies, middleware, status codes |
| Application | Use cases, transaction boundaries, idempotency, orchestration |
| Domain | Entities, value objects, invariants, schedule calculation, cycle period rules |
| Infrastructure | Eloquent persistence, Razorpay adapter, mail/WhatsApp adapters, queue jobs |
| Cross-domain | Application ports or domain events; no hidden table access |

### 14.3 Justified application ports

Add only these ports:

| Port | Owner | Adapter | Why |
|---|---|---|---|
| `PaymentGateway` | Billing | Razorpay | External provider, testability, no SDK in domain |
| `PaymentEventStore` | Billing | MySQL | Webhook idempotency |
| `NotificationSender` | Notification | Mail/WhatsApp | Channel abstraction and retry |
| `ScheduleCalculator` | Scheduling | Pure domain service | Deterministic date calculation |
| `SubscriptionCheckoutStore` | Subscription | MySQL | Transactional cycle creation |
| `DeliveryAllocationStore` | Fulfilment | MySQL | Transactional assignment/packing |
| `DeliverySlotReservationStore` | Fulfilment | MySQL | Existing justified port |
| `DeliveryAuditWriter` | Fulfilment | MySQL | Existing justified port |

Do not add repositories for Catalog, Identity, or Scheduling reads unless a real use case needs them.

### 14.4 Error contract

Define domain/application exceptions and map them once:

| Exception | HTTP | Code |
|---|---|---|
| `ScheduleRuleUnconfigured` | 422 | `SCHEDULE_RULE_UNCONFIGURED` |
| `SlotUnavailable` | 409 | `DELIVERY_SLOT_FULL` |
| `CycleNotPayable` | 409 | `CYCLE_NOT_PAYABLE` |
| `CheckoutConflict` | 409 | `CHECKOUT_CONFLICT` |
| `PaymentMismatch` | 409 | `PAYMENT_MISMATCH` |
| `ReservationExpired` | 409 | `RESERVATION_EXPIRED` |
| `DeliveryLocked` | 409 | `DELIVERY_LOCKED_AFTER_PACKED` |
| `OtpInvalid` | 422 | `OTP_INVALID` |
| `OtpExpired` | 422 | `OTP_EXPIRED` |
| `OtpAttemptsExceeded` | 429 | `OTP_ATTEMPTS_EXCEEDED` |

### 14.5 Transaction boundaries

- Checkout creation: one local transaction for subscription/cycle/payment row/reservations.
- Payment order call: outside the transaction.
- Payment verification: one transaction for payment/cycle/deliveries/slots.
- Expiry: one transaction per hold set.
- Delivery assignment: one transaction per delivery.
- Delivery OTP: one transaction per attempt.
- Admin correction: one transaction plus audit.

### 14.6 Lock order

Use one documented order everywhere:

1. `users` (first subscription only)
2. `subscriptions`
3. `subscription_cycles`
4. `payment_transactions`
5. `delivery_slots` ascending `id`
6. Reservation/delivery/audit writes

If the current cycle-first order is retained, document it and use it in payment and expiry too. Do not mix.

### 14.7 Admin boundary

- Separate `/api/v1/admin/...` route group.
- Role/permission middleware.
- Policies for every resource.
- Audit every privileged change.
- React admin only presents; Laravel enforces.

---

## 15. Prioritized implementation roadmap

### 15.1 P0 — before any paid launch

1. Lock the delivery composition rule.
   - Confirm one microgreen per delivery with full plan quantity.
   - Update `docs/business-rules/subscription-rules.md`, `docs/decisions/architecture-decisions.md`, and `docs/database/database-architecture.md`.
   - Define `subscription_cycle_varieties.grams_per_delivery` semantics.
   - Add invariant tests.

2. Commit Phase 3 Deliverable A.
   - Review `ReserveDeliverySlots`, its contract/store, provider binding, and tests.
   - Add configurable hold expiry.
   - Add a separate-connection concurrency test.

3. Build checkout creation.
   - `CreateSubscriptionCheckout` use case.
   - `POST /api/v1/subscriptions`.
   - Four distinct varieties, address ownership, active window, schedule calculation, idempotency key/hash.
   - Invoke `ReserveDeliverySlots`.
   - Domain exceptions and HTTP mapping.

4. Build Billing.
   - `payment_transactions` and `payment_webhook_events`.
   - Razorpay order creation.
   - Checkout signature verification.
   - Webhook signature verification.
   - Idempotent activation.
   - Payment status transitions.

5. Build expiry and race recovery.
   - Scheduler command.
   - Release holds and decrement capacity.
   - Late-payment re-reservation.
   - `payment_received_pending_scheduling`.
   - Admin replacement scheduling.

6. Build delivery creation and fulfilment operations.
   - Create four deliveries on payment.
   - Assignment until Packed.
   - Lock after Packed.
   - Delivery attempts.
   - Email OTP generation/verification/expiry.
   - Failure reasons.
   - Rescheduling.
   - Audit immutability.

7. Build admin authorization and APIs.
   - Permissions.
   - Policies.
   - Admin routes.
   - Audit.
   - React admin later.

### 15.2 P1 — high priority

- Bengaluru serviceability.
- Subscription renewal gate.
- Schedule calculator and availability API.
- Delivery window API.
- Notification outbox and WhatsApp.
- Refund and reconciliation.
- Admin payment visibility.
- Request IDs and structured logs.
- OpenAPI contract.
- CI and static analysis.
- Security headers and production TLS.

### 15.3 P2 — medium priority

- Status CHECK constraints.
- Default-address uniqueness.
- OTP active-challenge uniqueness.
- Reservation timestamps.
- Delivery OTP expiry.
- Plan billing interval removal.
- Pagination/cache for catalog.
- Queue worker and scheduler services in Compose.
- Audit search.
- Data retention jobs.

### 15.4 P3 — low priority

- Address delete.
- Customer profile update.
- Catalog filters/search.
- Admin reporting dashboards.
- Notification templates UI.
- Documentation cleanup.
- Remove empty placeholders.

### 15.5 Implementation sequence and dependencies

| Phase | Work | Depends on | Exit criteria |
|---|---|---|---|
| 0 | Decision lock and docs alignment | None | One delivery composition rule; docs and tests agree |
| 1 | Commit Phase 3 A, configurable hold, concurrency test | Phase 0 | Reservation slice committed and concurrency-proven |
| 2 | Checkout creation and schedule calculation | Phase 1 | Customer can create a pending cycle with four slots |
| 3 | Billing and Razorpay | Phase 2 | Verified payment activates a cycle exactly once |
| 4 | Expiry and late-payment recovery | Phase 3 | Holds expire safely; late payments recover |
| 5 | Delivery creation and fulfilment operations | Phase 3 | Four deliveries created; assignment/OTP/failure work |
| 6 | Admin APIs and React admin | Phase 5 | Operations can manage the full lifecycle |
| 7 | Notification outbox and WhatsApp | Phase 3, Phase 5 | Reliable email/WhatsApp with history |
| 8 | Hardening and launch | Phase 6, Phase 7 | Security, concurrency, CI, monitoring, backups verified |

Phases 4 and 5 can run in parallel after Phase 3. Phase 6 depends on Phase 5. Phase 7 can start after Phase 3 for payment receipts and after Phase 5 for delivery messages. Phase 8 is continuous but final before launch.

### 15.6 First development task

**First task: resolve the delivery composition conflict and commit the reservation slice.**

Concretely:

1. Owner confirms: one microgreen per delivery, with the full plan quantity per delivery.
2. Update the three conflicting documents.
3. Define `subscription_cycle_varieties.grams_per_delivery` as the full plan grams for that delivery’s variety, or rename/redefine it if a different model is chosen.
4. Add an invariant test that a delivery’s `quantity_grams` equals the cycle’s `grams_per_delivery`.
5. Review and commit Phase 3 Deliverable A with configurable hold expiry and a separate-connection concurrency test.

This is the smallest task that prevents building checkout, payment, and fulfilment on contradictory rules.

After that, the next task is `CreateSubscriptionCheckout` plus `POST /api/v1/subscriptions`.

---

## 16. Five most critical findings

1. **No billing implementation exists.**
   - No Razorpay, payment tables, order creation, verification, webhooks, idempotency, refunds, or reconciliation.
   - Evidence: `backend/app/Domain/Billing/.gitkeep`; no payment migrations; no payment routes; no Razorpay config in `backend/config/services.php:17-36`.
   - Impact: the business cannot collect or verify money.
   - Priority: P0.

2. **No checkout or cycle-creation flow exists.**
   - Subscription and Scheduling have models only. No API creates a subscription, cycle, varieties, window, schedule, or reservation.
   - Evidence: `backend/app/Domain/Subscription/` contains only Infrastructure models; `backend/routes/api.php:10-50`.
   - Impact: customers cannot start a subscription.
   - Priority: P0.

3. **The core delivery composition rule conflicts between code and documents.**
   - Actual deliveries use one microgreen and one quantity. Documents require four varieties per delivery and `delivery_items`. Tests mix `12.50` variety grams with full plan delivery grams.
   - Evidence: `deliveries` migration:25-26; `docs/business-rules/subscription-rules.md:35,48,60`; `docs/database/database-architecture.md:191-213`; `ReserveDeliverySlotsTest.php:450-456`; `DeliveryTest.php:385-390`.
   - Impact: checkout and delivery creation would encode the wrong product.
   - Priority: P0.

4. **Expiry and payment-race recovery are absent.**
   - No scheduler, release path, capacity decrement, late-payment re-reservation, or `payment_received_pending_scheduling` workflow.
   - Evidence: no schedule/command; `EloquentDeliverySlotReservationStore` has increment only (`:94-99`).
   - Impact: capacity leaks and paid customers can lose slots.
   - Priority: P0.

5. **Authorization and admin operations are not implemented.**
   - Only customer addresses have a policy. Roles exist but permissions do not. No admin routes or policies for subscriptions, payments, deliveries, or audits.
   - Evidence: `AppServiceProvider.php:28`; `RolePermissionSeeder.php:12-19`; `backend/routes/api.php:39-50`.
   - Impact: no safe operational control plane.
   - Priority: P0.

---

## 17. Assumptions and unverified items

### Assumptions

- The conversation decision “one microgreen per delivery with full plan quantity” is authoritative over the older documents.
- `delivery_attempts.failure_reason` values in the migration are the approved set.
- `deliveries.status` values in the migration are the approved set.
- The reservation table is the hold record; there is no separate pending-delivery placeholder.
- Production uses MySQL 8.4 and Redis as documented.
- Existing tests were green in the previous session; this audit did not run them.

### Unverified

- Actual migrated database state.
- Runtime concurrency behaviour.
- Production Nginx, TLS, DNS, and secrets.
- Razorpay account configuration.
- React admin application.
- Frontend API integration.
- Test results and coverage.
- Performance and load behaviour.
- Backup and restore readiness.

---

## 18. Final statement

No application source, migration, configuration, database record, or Git state was changed during this audit. This report is the only file created by this audit.

Implementation must not start until the delivery composition rule, checkout/payment scope, and admin authorization model are approved.
