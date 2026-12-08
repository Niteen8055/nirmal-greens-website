# Deployment Guide

This document describes the recommended deployment topology. It is not a production runbook until server access, DNS, provider choices, secrets, backup policies and infrastructure sizing are confirmed.

## 1. Production topology

| Component | Host / deployment |
|---|---|
| PHP storefront | `www.nirmalgreens.com` |
| React admin static build | `admin.nirmalgreens.com` |
| Laravel API | `api.nirmalgreens.com` |
| MySQL | Private managed/database network; never public |
| Redis | Private network; never public |
| Queue workers | Separate supervised worker process/container |
| Scheduler | One Laravel scheduler process executing every minute |
| Media storage | S3-compatible private/public buckets as appropriate |

Use Nginx and PHP-FPM for the PHP storefront and Laravel API. The admin is served as static files from `admin/dist/` with SPA fallback routing configured in Nginx.

The Laravel Nginx document root must point to `backend/public` only.

## 2. Environment configuration

Maintain separate environment configurations for local, staging and production.

Backend environment categories:

- `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_KEY`
- Database host/name/user/password
- Redis host/password/port and queue/cache settings
- Session domain, secure cookie and Sanctum stateful domains
- CORS allowed origins
- Approved payment provider credentials and webhook secret, only after the payment flow is confirmed
- Email provider/SMTP credentials
- Meta WhatsApp Cloud API token, phone-number ID and app configuration
- Object storage credentials
- Logging and monitoring DSNs

Admin environment categories:

- Public API base URL
- Non-secret application/build configuration only

Storefront environment categories:

- Public API base URL and other public settings only

Never put payment-provider secrets, SMTP passwords, WhatsApp access tokens or database credentials into browser-exposed frontend environment variables.

## 3. Build and deployment separation

- Storefront: run the existing root Gulp production build and deploy the PHP files plus generated `dist/` assets.
- React admin: run its production build from `admin/` and deploy `admin/dist/`.
- Laravel API: install production Composer dependencies, deploy backend code, run reviewed migrations, clear/rebuild Laravel caches and restart queue workers.

Deploy each application independently when possible. Coordinate API contract changes with both clients.

## 4. Database operations

- Use automated encrypted backups and test restores regularly.
- Restrict database network access to application/worker hosts.
- Use separate database users with least privilege.
- Runtime application account: `SELECT`, `INSERT`, `UPDATE`, `DELETE` only on required tables. No `DROP`, `ALTER`, `CREATE`, `TRIGGER` or `TRUNCATE` capability.
- Migration account: elevated privileges for reviewed schema changes. Never use the runtime account for migrations.
- Run migrations as a controlled deployment step after backup and review.
- Do not use destructive migrations to remove business history.
- MySQL `TRUNCATE` bypasses `DELETE` triggers. Runtime account must not hold `DROP` privilege.
- With binary logging enabled, non-`SUPER` migration accounts need `log_bin_trust_function_creators=1` to create triggers. Set this as a reviewed server setting.
- Monitor disk capacity, slow queries, connections, replication/backup health and failed jobs.

## 5. Queue and scheduler operations

- Run Laravel queue workers under Supervisor, systemd or container orchestration.
- Run Horizon if Redis queues are selected and Horizon is part of the deployed stack.
- Run `php artisan schedule:run` every minute from cron or an equivalent scheduler.
- Configure queue retry/backoff and failed-job monitoring.
- Ensure only the intended scheduler instance executes singleton-sensitive tasks, or use Laravel scheduler overlap/one-server controls where appropriate.

## 6. Observability and security

- Enable HTTPS and renew certificates automatically.
- Set secure headers and appropriate content security policy after testing frontend requirements.
- Set `APP_DEBUG=false` in production.
- Centralise logs and alert on payment/webhook failures, failed queue jobs and scheduling failures.
- Use Sentry or an equivalent error-monitoring service if selected.
- Audit privileged changes to plans, schedule rules, slot capacity, refunds and customer records.
- Rate-limit OTP, login, payment-order and other abuse-prone endpoints.
- Verify approved payment-provider webhook signatures and protect the endpoint from replay/duplicate processing.

## 7. Pre-launch checklist

- [ ] Confirm repository history and restore/retain intended backend files.
- [ ] Confirm production PHP/Laravel/Node/MySQL versions and security patches.
- [ ] Configure DNS and HTTPS for all three hostnames.
- [ ] Configure Sanctum, session domain, CSRF and CORS.
- [ ] Confirm the launch payment method, then configure approved payment-provider credentials and webhook URL.
- [ ] Configure WhatsApp opt-in and approved templates where applicable.
- [ ] Configure transactional email provider and sender-domain authentication.
- [ ] Configure database backups and perform a restore drill.
- [ ] Test payment success, failure, duplicate webhook and refund flows.
- [ ] Test delivery cutoff boundaries and slot concurrency.
- [ ] Test the four-delivery fulfilment lifecycle.
- [ ] Verify queues, scheduler, logs, monitoring and alerts.
- [ ] Confirm privacy policy, consent, retention and applicable food/business compliance requirements.
