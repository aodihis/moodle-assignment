# 0005. How an import behaves

- Status: Superseded by [0008](./0008-imports-at-once.md)
- Date: 2026-12-14
- Affects: `apps/backend`, `apps/frontend`, `packages/db`

## Context

The brief does not say what happens to a file with some bad rows, to names that repeat on every row,
to a second import, or to an import before the tables exist.

## Decision

- Valid rows are applied in one transaction, even when others are rejected.
- A person's names come from their newest `source_updated_at`, the first row on a tie. Conflict rows
  and every skipped row change no names.
- A new name is an `update` on the row it comes from only. The person's other unchanged rows stay
  `unchanged`. A newer stored name, from another course, is kept and makes no row an `update`.
- An import that starts while another is running says so, waits, then runs.
- The CLI exits 0 when done, even with rejected rows, 1 on a file or database failure and 2 on bad
  arguments.
- An import before `create-schema` fails and says to run it, so the CLI never creates tables unasked. A
  dry run works, as on an empty database.

## Consequences

Nobody has to guess when to retry a second import.
