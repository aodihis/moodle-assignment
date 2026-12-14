# 0006. Mago and PHPStan for PHP

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/backend`, `packages/db`, `packages/logger`, `packages/api-contract/php`, `mago.toml`, `tooling/mago`

## Context

PHP needs the same gate as TypeScript, with the house rules and PSR-12.

## Decision

Lint and format with Mago, configured once at the root. It replaces PHP-CS-Fixer. PHPStan stays as the
type check.

## Consequences

- `tooling/mago` is a copy of `aodihis/lint-rules`.
- Composer is needed at the root as well as in `apps/backend`.
