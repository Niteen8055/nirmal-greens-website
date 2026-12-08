# Technology Stack

## 1. Selected stack

| Layer | Technology | Responsibility |
|---|---|---|
| Public storefront | Existing PHP templates | Customer-facing marketing and subscription experience |
| Storefront CSS | Bootstrap 5 + SCSS | Responsive presentation |
| Storefront JavaScript | Vanilla JavaScript | Existing interactions and API calls |
| Admin frontend | React 19 + TypeScript | Internal admin SPA |
| Admin build tool | Vite | Development server and production build |
| Admin routing | React Router | Client-side routes |
| API state | TanStack Query | Server-state fetching, caching and mutations |
| HTTP client | Axios | API communication and CSRF setup |
| UI components | shadcn/ui | Reusable accessible UI primitives |
| Admin styling | Tailwind CSS 4 | Admin application styling |
| Forms | React Hook Form + Zod | Form state and client-side validation |
| Data tables | TanStack Table | Filtering, sorting and pagination UI |
| Charts | Recharts | Admin dashboard visualisations |
| Backend | Laravel 13 | REST API and business logic |
| Backend language | PHP 8.4 baseline | Laravel runtime |
| Database | MySQL 8.4 LTS | Transactional business data |
| Authentication | Laravel Sanctum | First-party SPA session authentication |
| Authorization | Laravel Policies + Spatie Laravel Permission | Backend roles and permissions |
| Cache and queue | Redis | Cache, queue transport and distributed coordination |
| Queue monitoring | Laravel Horizon | Redis queue visibility and operations |
| Payments | Provider and flow pending confirmation | Manual Razorpay Orders is a candidate; AutoPay is not confirmed for launch and may be considered later |
| Messaging | Meta WhatsApp Cloud API | WhatsApp notifications, subject to opt-in and applicable pricing |
| Email | Laravel Mail + SMTP/API provider | Transactional email |
| File storage | S3-compatible object storage | Product, batch and operational files |
| Backend testing | Pest / PHPUnit | Unit and feature tests |
| React testing | Vitest + React Testing Library | Component and frontend logic tests |
| End-to-end testing | Playwright | Browser workflows across apps |
| Local environment | Docker Compose | Repeatable development services |
| Production web server | Nginx + PHP-FPM | PHP and Laravel hosting |

## 2. Stack rules

- Keep the existing root `package.json` dedicated to the PHP storefront's Gulp build.
- Keep React dependencies and scripts in `admin/package.json`.
- Keep PHP dependencies in `backend/composer.json` and commit `composer.lock`.
- Commit the root and admin `package-lock.json` files.
- Do not install Filament as a second admin UI while the React admin is the selected approach.
- Do not introduce microservices, Kafka, MongoDB or GraphQL for the initial release.
- Use REST/JSON APIs under `/api/v1/`.

## 3. Authentication recommendation

Use Laravel Sanctum's stateful SPA authentication with secure session cookies for the React admin. Configure the actual production subdomains in Sanctum's stateful domain list, CORS and session settings. Use HTTPS, secure/HttpOnly cookies and CSRF protection.

Do not store long-lived access tokens in browser `localStorage` for the first-party admin SPA. If a future mobile or third-party client requires bearer tokens, add a separately scoped token flow.

## 4. Runtime and version policy

The selected baseline is Laravel 13 with PHP 8.4 and MySQL 8.4 LTS. React 19 is the admin major version. Exact patch versions should be checked for compatibility and pinned in lock files when each application is initialized.

Before production deployment, verify the currently supported PHP/Laravel/Node/MySQL patch versions and security updates. Do not assume a version remains supported indefinitely merely because it appears in this architecture document.

## 5. Why a modular monolith

The initial workload is one storefront, one admin application, a subscription workflow and four weekly deliveries per 30-day cycle. A single Laravel application divided into domains is easier to test, deploy, observe and operate than a set of microservices at this stage.

Redis queues handle asynchronous emails, WhatsApp messages and other background work. Introduce additional infrastructure only when measured traffic or operational constraints justify it.
