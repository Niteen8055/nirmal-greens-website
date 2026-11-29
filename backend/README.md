# Nirmal Greens Backend

Fresh Laravel 13 REST API for Nirmal Greens. The public PHP storefront remains at the repository root. The React admin application will be added later under `admin/`.

## Requirements

- Docker Desktop or Docker Engine with Docker Compose.
- Git.
- No host PHP or Composer installation is required.

The application container uses PHP 8.4. MySQL 8.4 and Redis run in separate containers.

## Local setup

Run these commands from the repository root:

```bash
cp .env.example .env
cp backend/.env.example backend/.env
docker compose build app
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose up -d
```

The root `.env` configures Docker Compose. `backend/.env` configures Laravel. Keep database and Redis credentials consistent between both files. Both files are ignored by Git.

Check service status:

```bash
docker compose ps
```

Open the health endpoint:

```bash
curl http://localhost:8080/api/v1/health
```

Expected response:

```json
{
  "status": "ok",
  "application": "Nirmal Greens",
  "api_version": "v1"
}
```

The health response is intentionally flat. The final business API response envelope remains pending in `docs/api/api-conventions.md` and must be decided before business endpoints are added.

## Docker services

| Service | Purpose | Public port |
|---|---|---|
| `app` | PHP 8.4-FPM and Composer | None |
| `nginx` | Laravel HTTP entry point | `${NGINX_PORT:-8080}` |
| `mysql` | MySQL 8.4 database | None |
| `redis` | Redis cache, queue, and session store | None |

MySQL and Redis are not exposed publicly. Their data uses named Docker volumes.

Common commands:

```bash
docker compose up -d
docker compose logs -f app nginx mysql redis
docker compose restart app nginx
docker compose down
```

`docker compose down -v` deletes local database and Redis volumes. Use it only when destroying local data is intentional.

## Environment

`backend/.env.example` includes safe placeholders for:

- Application name, environment, URL, key, and timezone.
- MySQL connection and UTF-8 settings.
- Redis connection, cache, queue, and session settings.
- Sanctum stateful domains.
- CORS allowed origins.
- Session cookie behavior.
- Mail placeholders.

Application timestamps use UTC. Business scheduling uses `Asia/Kolkata` through `config/business.php`.

Never commit `.env`, production credentials, payment secrets, or API tokens.

## API structure

- Base path: `/api/v1`.
- Current endpoint: `GET /api/v1/health`.
- Controllers live under `app/Http/Controllers/Api/V1/`.
- Routes live in `routes/api.php`.
- Controllers remain thin and delegate future business operations to application handlers.
- API Resources shape future resource responses.

Sanctum is installed and configured for first-party SPA session authentication:

- `statefulApi()` middleware is enabled.
- CSRF protection remains enabled.
- Credentialed CORS uses explicit allowed origins.
- Stateful domains are environment-configurable.
- No login, registration, OTP, token issuance, or authorization workflows are implemented yet.
- No personal access token migration is included because SPA session authentication does not require it.

## Domain architecture

The backend is a modular monolith. Domain directories exist under `app/Domain/`:

- `Identity`
- `Catalog`
- `Subscription`
- `Scheduling`
- `Fulfilment`
- `Billing`
- `Notification`

Conventions:

- Domain code has no Laravel, HTTP, Eloquent, or payment SDK imports.
- Application handlers own use cases and transaction boundaries.
- Infrastructure owns persistence and external service adapters.
- Controllers coordinate HTTP input, authorization, application calls, and responses.
- Cross-domain operations use application interfaces or domain events.
- Do not create empty models, repositories, or services only to populate folders.
- Do not add business migrations or features without an approved phase.

The PSR-4 namespace `App\\Domain\\` maps to `app/Domain/`.

## Testing

The project uses PHPUnit. The health feature test does not use a database.

```bash
docker compose run --rm app php artisan test
docker compose run --rm app php artisan test --filter=HealthTest
docker compose run --rm app php artisan route:list --path=api/v1
docker compose run --rm app vendor/bin/pint --dirty
```

Future persistence tests must use an isolated test database. Never run tests or migrations against a development or production database without approval.

## Development workflow

1. Read root `AGENTS.md`, `backend/AGENTS.md`, and relevant documents under `docs/`.
2. Inspect existing sibling files before adding code.
3. Use Artisan generators for Laravel files.
4. Keep business rules out of controllers and React clients.
5. Add tests for changed behavior.
6. Run the narrowest relevant tests, Pint, Composer validation, and route listing.
7. Review `git diff` before reporting completion.

## Phase 1 boundaries

Phase 1 establishes only the Laravel foundation, Docker environment, Sanctum configuration, health endpoint, and tests. It does not implement business migrations, authentication workflows, subscriptions, scheduling, payments, or the React admin application.
