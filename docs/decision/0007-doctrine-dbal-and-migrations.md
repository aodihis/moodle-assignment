# 0007. Doctrine DBAL and Migrations for the database

- Status: Accepted
- Date: 2026-12-14
- Affects: `packages/db`, `apps/backend`

## Context

The database needs a query layer and a repeatable way to change its schema.

## Decision

Use Doctrine DBAL for queries and Doctrine Migrations for schema changes, without the ORM. `packages/db`
holds both. `apps/backend/bin/migrations.php` reads the environment and runs the commands.

## Consequences

- Repositories write SQL or use the DBAL query builder. There are no entities.
- Schema changes are hand-written migrations.
