# 0001. Monorepo managed by moon

- Status: Accepted
- Date: 2026-12-14
- Affects: whole repo, `.moon`, `apps`, `packages`

## Context

The backend is PHP and the frontend is TypeScript, and both share contracts.

## Decision

Keep them in one repository. moon runs the tasks of both languages; pnpm and Composer install dependencies.

## Consequences

- Deployables live in `apps/`, shared code in `packages/`.
- Task names are the same in every project.
