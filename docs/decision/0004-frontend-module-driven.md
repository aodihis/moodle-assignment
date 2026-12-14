# 0004. Frontend is module-driven

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/frontend`

## Context

Reusable feature code needs an obvious home, and pages already have one in TanStack Router.

## Decision

Pages live in `src/routes/`. Reusable feature code lives in `src/modules/<module-name>/`, with
`components/`, `hooks/` and `types.ts`. See [frontend rules](../rules/frontend.md).

## Consequences

- Single-use code stays in its route file.
- Folders are created when the first file needs them.
