# System Architecture

## 1. Architecture decision

Use a **single Git repository (monorepo)** containing three independently built applications:

1. The existing PHP public storefront at the repository root.
2. A standalone React + TypeScript admin application in `admin/`.
3. A Laravel REST API backend in `backend/`.

The applications share one central business database through the Laravel backend. The public storefront and React admin must not connect directly to MySQL.

The backend is a **modular monolith organised by business domain**, not a set of microservices. Each domain has clear ownership of its models, application actions, services, events and policies. Start with one deployable Laravel application and split services only when measured scale or operational requirements justify it.

## 2. Application responsibilities

### Public storefront — repository root

Current technology: PHP templates, Bootstrap 5, SCSS, Gulp and vanilla JavaScript.

Responsibilities:
- Present the Nirmal Greens brand, products and three subscription plans.
- Let customers register/sign in, manage addresses, select a plan and select four microgreens.
- Let customers choose one Morning or Evening window per cycle and complete a manual per-cycle payment.
- Show subscription and delivery information through API calls.

The existing storefront should remain in place. Do not rewrite it as React as part of the backend work.

### Admin application — `admin/`

Technology: React, TypeScript, Vite and the selected admin UI libraries.

Responsibilities:
- Dashboard and operational reporting.
- Customer and address management.
- Microgreen catalogue and subscription plan management.
- Subscription and cycle management.
- Delivery schedule, slot capacity and fulfilment operations.
- Cultivation batch and doorstep-harvest records.
- Payment, refund and webhook visibility.
- Notification logs, roles, permissions and settings.

React is a presentation client. It does not own business rules, payment verification, price calculations or delivery-date calculations.

### API backend — `backend/`

Technology: Laravel 13 and PHP 8.4 baseline.

Responsibilities:
- Authentication and authorization.
- Product and plan catalogue.
- Subscription and 30-day cycle lifecycle.
- Delivery rule evaluation and slot reservation.
- Payment provider integration, signature verification and webhook processing once the payment flow is approved.
- Fulfilment and harvest record management.
- Email and WhatsApp notification orchestration.
- Audit logging and administrative APIs.

## 3. Production hostnames

Recommended deployment layout:

| Application | Hostname | Web root |
|---|---|---|
| Public storefront | `www.nirmalgreens.com` | Existing repository root / public storefront root |
| React admin | `admin.nirmalgreens.com` | `admin/dist/` |
| Laravel API | `api.nirmalgreens.com` | `backend/public/` |

The Laravel web server document root must point to `backend/public`, never the backend project root.

All production applications must use HTTPS. Configure Sanctum stateful domains, CORS, session cookie domain, trusted proxies and CSRF handling for the actual production hostnames.

## 4. High-level request flow

```mermaid
flowchart TB
    Storefront[PHP public storefront]
    Admin[React admin SPA]
    API[Laravel REST API]
    DB[(MySQL)]
    Redis[(Redis)]
    Queue[Laravel queue workers]
    PaymentProvider[Payment provider TBD]
    WhatsApp[WhatsApp Cloud API]
    Email[Email provider]

    Storefront -->|HTTPS JSON API| API
    Admin -->|HTTPS JSON API| API
    API --> DB
    API --> Redis
    Redis --> Queue
    API <-->|Approved payment flow| PaymentProvider
    Queue --> WhatsApp
    Queue --> Email
```

## 5. Domain boundaries

| Domain | Owns |
|---|---|
| Identity | Users, OTP challenges, customer addresses, roles and permissions |
| Catalog | Microgreens and subscription plans |
| Subscription | Subscriptions, 30-day cycles and selected cycle varieties |
| Scheduling | Delivery rules, delivery windows, date slots and slot allocation |
| Fulfilment | Customer-specific produce allocation, deliveries, delivery attempts, delivery confirmation OTPs and delivery audits. Cultivation and sourcing are client-handled and outside the backend scope. |
| Billing | Payment decision, payment transactions, approved provider integration, webhook events and refunds. Payment method is pending confirmation. |
| Notification | Notification preferences, templates, outbox and channel adapters |

Cross-domain interactions should use application actions, domain events or clearly defined interfaces. Avoid controllers directly updating tables owned by several domains.

## 6. Core lifecycle

1. Customer selects a plan and four microgreens. Each selected variety is assigned to one delivery in selection order.
2. Backend creates a subscription (if this is the customer's first cycle) and a 30-day cycle in `awaiting_payment` state.
3. Backend calculates the four delivery dates using the configured booking rule.
4. Customer chooses one eligible Morning or Evening window for the cycle; the backend reserves all four slots transactionally with a 15-minute hold.
5. Backend starts the payment flow for the 30-day cycle once it is approved. The payment provider and flow are pending business confirmation.
6. Payment confirmation is verified by the backend and/or a validated provider webhook after the flow is approved.
7. The cycle becomes paid and the four pending deliveries become scheduled.
8. Fulfilment teams deliver each customer's assigned microgreen on its scheduled date and record delivery status. Customer-specific produce allocation is reserved before harvesting; cultivation and sourcing are handled by the client.
9. Renewal payment follows the approved payment flow. AutoPay is not confirmed for the current launch and may be considered in the future.

## 7. Security boundaries

- Only Laravel may read or write business database records.
- React route guards improve navigation but do not replace Laravel authorization.
- Enforce roles and permissions in middleware, policies and application actions.
- Keep approved payment-provider secret keys and webhook secrets only on the backend.
- Verify payment-provider signatures server-side once the payment flow is approved.
- Do not expose OTP values, payment secrets or sensitive provider payloads to the browser.
- Use HTTPS, secure cookies, CSRF protection, rate limits and audit logs.

## 8. Deployment units

The three applications may be deployed independently from the same Git repository. A storefront-only deployment should not require rebuilding the Laravel API, and an admin-only deployment should not require rebuilding the PHP storefront. Shared API contract changes must be versioned and coordinated.
