# Repository Structure

## 1. Recommended monorepo

Keep the existing PHP storefront at the repository root. Add `admin/` for React, `backend/` for Laravel and retain `docs/` for shared engineering documentation.

```text
nirmal-greens/
├── index.php                    # Existing PHP storefront entry point
├── includes/
├── sections/
├── img/
├── src/
│   ├── scss/
│   └── js/
├── dist/                        # Generated storefront build output (ignored)
├── package.json                 # Existing Gulp/storefront dependencies
├── package-lock.json
├── gulpfile.js
│
├── admin/                       # React + TypeScript admin application
│   ├── public/
│   ├── src/
│   │   ├── app/
│   │   ├── assets/
│   │   ├── components/
│   │   │   ├── common/
│   │   │   └── ui/
│   │   ├── features/
│   │   │   ├── auth/
│   │   │   ├── dashboard/
│   │   │   ├── customers/
│   │   │   ├── subscriptions/
│   │   │   ├── deliveries/
│   │   │   ├── microgreens/
│   │   │   ├── payments/
│   │   │   ├── notifications/
│   │   │   └── settings/
│   │   ├── hooks/
│   │   ├── layouts/
│   │   ├── lib/
│   │   ├── routes/
│   │   ├── services/
│   │   ├── types/
│   │   └── main.tsx
│   ├── tests/
│   ├── .env.example
│   ├── package.json
│   ├── package-lock.json
│   ├── tsconfig.json
│   └── vite.config.ts
│
├── backend/                     # Laravel API application
│   ├── app/
│   │   ├── Domain/
│   │   │   ├── Identity/
│   │   │   ├── Catalog/
│   │   │   ├── Subscription/
│   │   │   ├── Scheduling/
│   │   │   ├── Fulfilment/
│   │   │   ├── Billing/
│   │   │   └── Notification/
│   │   ├── Http/
│   │   └── Providers/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   │   ├── migrations/
│   │   ├── seeders/
│   │   └── factories/
│   ├── routes/
│   ├── storage/
│   ├── tests/
│   ├── .env.example
│   ├── composer.json
│   ├── composer.lock
│   └── artisan
│
├── docs/
│   ├── architecture/
│   ├── database/
│   ├── business-rules/
│   ├── api/
│   ├── deployment/
│   └── decisions/
│
├── infrastructure/
│   ├── docker/
│   ├── nginx/
│   └── scripts/
├── docker-compose.yml
├── .gitignore
└── README.md
```

This is a target structure. Do not move existing files solely to match this diagram unless a separate migration task is approved. In particular, the existing storefront currently resides at the repository root.

## 2. Dependency ownership

| File | Owns |
|---|---|
| Root `package.json` | Gulp, Sass and existing storefront tooling |
| `admin/package.json` | React, Vite, TypeScript and admin UI tooling |
| `backend/composer.json` | Laravel and backend PHP packages |
| Root `docker-compose.yml` | Local service orchestration |
| `docs/` | Architecture, database, business rules and API contracts |

Each application should be buildable independently.

## 3. Environment files

- Commit `.env.example` files with safe placeholder values.
- Never commit real `.env` files, payment secrets, OTP secrets, WhatsApp tokens or database passwords.
- Keep frontend-exposed Vite variables non-secret. Anything prefixed for exposure to browser code must be treated as public.
- Store approved payment-provider keys and webhook secrets only in the Laravel backend environment, after the payment flow is confirmed.

## 4. Git protection before backend work

The supplied project analysis reported that backend files were missing from the analyzed working tree and appeared as uncommitted deletions. Before restoring, creating or replacing `backend/`:

1. Run `git status --short` and inspect the output.
2. Inspect relevant diffs and recent commits.
3. Determine whether deleted backend files contain work that must be restored.
4. Do not run `git reset`, `git clean`, `git checkout -- .`, broad stash or destructive restore commands without explicit approval.
5. Preserve all pre-existing staged and unstaged changes.

## 5. Suggested local ports

| Application | Development URL |
|---|---|
| Existing PHP storefront | `http://127.0.0.1:8000` (or current configured port) |
| React admin | `http://localhost:5173` |
| Laravel API | `http://127.0.0.1:8001` |

These are local development examples. Sanctum, CORS and cookie settings must match the actual hostnames used during development.
