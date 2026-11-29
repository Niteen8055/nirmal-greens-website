# Nirmal Greens — Engineering Documentation

This documentation pack describes the proposed monorepo, technology stack, backend architecture, database model, subscription rules, delivery scheduling, manual Razorpay billing, API conventions and deployment approach for Nirmal Greens.

## Documentation map

| Document | Description |
|---|---|
| [System architecture](architecture/system-architecture.md) | Applications, responsibilities and request flows |
| [Technology stack](architecture/technology-stack.md) | Selected frontend, backend, database and infrastructure technologies |
| [Repository structure](architecture/repository-structure.md) | Recommended single-repository layout |
| [Database architecture](database/database-architecture.md) | Domains, tables, columns, relationships and constraints |
| [Entity relationship diagram](database/er-diagram.md) | Mermaid ER diagram for the core database |
| [Migration sequence](database/migrations-sequence.md) | Safe order for creating migrations and seed data |
| [Subscription rules](business-rules/subscription-rules.md) | Plans, quantities, variety selection and monthly cycles |
| [Delivery scheduling](business-rules/delivery-scheduling.md) | Booking cutoffs, dates, time windows and slot reservation |
| [Payment rules](business-rules/payment-rules.md) | Manual monthly payments using Razorpay Orders |
| [API conventions](api/api-conventions.md) | API versioning, authentication, errors and initial endpoints |
| [Deployment guide](deployment/deployment-guide.md) | Suggested production topology and operational checklist |
| [Architecture decisions](decisions/architecture-decisions.md) | Decisions made and items still requiring business confirmation |

## Scope and source notes

This pack is based on the Nirmal Greens business profile, the uploaded frontend project analysis, and the requirements and decisions provided during the architecture discussion.

The current project analysis describes the existing public storefront as a PHP 8 template application using Bootstrap 5, SCSS, Gulp and vanilla JavaScript. It also reports that the `backend/` directory was absent from the analyzed working tree and that backend files appeared as uncommitted deletions. Inspect the actual current Git status and history before creating, restoring or replacing any backend files.

## Important status labels

- **Confirmed** — explicitly selected or stated by the business owner.
- **Recommended** — an engineering recommendation to implement the confirmed requirements safely.
- **Pending confirmation** — a business rule that is not yet sufficiently specified. Do not silently hardcode it.

## Before implementation

1. Inspect the current repository and protect all existing/uncommitted work.
2. Resolve the pending Friday-after-12-PM delivery weekday.
3. Confirm the exact-12:00-PM cutoff behaviour.
4. Confirm how each plan's total grams are divided across the four selected varieties.
5. Confirm whether customers choose one delivery window for the whole cycle or a window separately for each delivery.
6. Confirm how monthly cycle start/end dates and renewal due dates are anchored.

The documents intentionally retain these open questions rather than inventing business policy.
