# 0005. oxlint and oxfmt for TypeScript

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/frontend`, `packages/api-contract`, `packages/ui`, `.oxlintrc.json`, `.oxfmtrc.json`, `tooling/oxlint`

## Context

Every TypeScript package must pass the same gate, including our house rules, which are an oxlint plugin.

## Decision

Lint with oxlint and format with oxfmt, configured once at the root. They replace ESLint and Prettier.

## Consequences

- `tooling/oxlint` is a copy of `aodihis/lint-rules`, with local changes listed in its README.
- Warnings fail the gate.
