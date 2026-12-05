# ADR 0001: Modular monolith over microservices

**Status:** Accepted · 2026-12-05

## Context

SkyGo is a mini-PSS: reservations, inventory, fares, ticketing, payments and
departure control — one backend serving a customer site and an admin SPA.
The spec demands strict transactional correctness (no double-selling), which
is easiest to guarantee when inventory, bookings and payments share one
database and one transaction boundary.

## Decision

One Laravel 13 application (`apps/api`) organized as domain modules under
`app/Domain/<Module>` with HTTP isolated under
`app/Http/Controllers/Api/V1/<Module>`:

Identity · MasterData · Fleet · Network · Inventory · Pricing · Booking ·
Payments · Ticketing · Servicing · Operations · Content · Reporting ·
Notifications · Audit

Rules:

- Cross-module reads go through another module's public Actions/Queries,
  never its tables directly.
- No module reaches across module boundaries in migrations except via
  documented shared keys (`company_id`, `branch_id`, `user_id`).
- If a module ever needs to scale independently (search reads, document
  generation), it extracts behind its existing Action boundary — the API
  contract doesn't change.

## Consequences

- One deployable, one migration set, one OpenAPI spec → generated TS client
  stays honest.
- Inventory correctness lives in one MariaDB/InnoDB transaction boundary.
- Risk: module entanglement — mitigated by Larastan and review, and by the
  Action-boundary rule above.

## Alternatives considered

- Microservices: rejected — distributed transactions would fight the
  no-oversell guarantees; premature for this team size.
- Plain Laravel without modules: rejected — 15 domains need enforced
  boundaries to stay navigable.
