# Nirmal Greens Backend Instructions

## Scope

- This is a fresh Laravel 13 API built on PHP 8.4.
- Do not recover, copy, or reuse the historical backend implementation.
- Keep the public PHP storefront at the repository root unchanged.
- Keep the future React admin application under `admin/`, outside this backend.

## Runtime and commands

- Use the Docker PHP 8.4 container for Composer, Artisan, tests, and Pint.
- Do not downgrade Laravel for host PHP 8.3.
- Run commands from the repository root with `docker compose run --rm app ...`.
- MySQL 8.4 and Redis must remain private Docker services.

## Architecture

- Use `app/Domain/<Context>/` for domain code.
- Keep Domain code free of Laravel, HTTP, Eloquent, and external SDK imports.
- Put use cases in `Application/` and prefer invokable handlers.
- Put Eloquent models, repositories, and provider adapters in `Infrastructure/`.
- Keep API controllers thin.
- Use application interfaces or domain events across domain boundaries.
- Do not create empty models, repositories, or services without a real use case.

## API

- Version all business endpoints under `/api/v1/`.
- Use Form Requests, API Resources, policies, and explicit transactions where applicable.
- The health endpoint uses a flat response only because the final business API envelope is unresolved.
- Do not invent the final response envelope before the architecture decision is approved.

## Authentication and security

- Sanctum stateful SPA authentication is the approved direction.
- Keep CSRF protection enabled.
- Use explicit credentialed CORS origins; never allow wildcard origins with credentials.
- Keep secrets in environment configuration only.
- Do not implement login, registration, OTP, or token workflows before their approved phase.
- Enforce authorization in Laravel, never only in React.

## Database and scheduling

- Do not run business migrations without explicit approval.
- Store timestamps in UTC.
- Use `Asia/Kolkata` for business scheduling through `config/business.php`.
- Do not invent unresolved subscription, cutoff, allocation, cycle, or slot-hold rules.

## Testing

- Use PHPUnit and existing test conventions.
- Feature-test HTTP behavior.
- Keep the health test database-free.
- Use an isolated test database for future persistence tests.
- Run the narrowest relevant test first, then Pint and broader checks when needed.

## Completion

- Report files changed, commands executed, results, and unresolved decisions.
- Review the Git diff before finishing.
- Stop after the approved phase; do not start Phase 2 without review.
