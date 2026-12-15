# 0008. Imports may run at once

- Status: Accepted
- Date: 2026-12-16
- Affects: `apps/backend`, `apps/frontend`, `packages/db`, `packages/api-contract`

## Context

[0005](./0005-importing.md) made an import wait while another ran. Two files with different data
waited for nothing. When two files meet on the same data, the one applied second must not undo the
newer one.

## Decision

- Imports and applies may run at once. Only imports of the same people wait for each other, then run.
  Nothing says so: there is no notice, on the command line or on the page.
- A row is never written over a newer stored one, whichever import
  applies first. The result lists what was written and what was skipped.
- When the times are the same, [0002](./0002-identity-and-updates.md) still holds: the file is the source of
  truth, so other values are an update and the same values are `unchanged`.
- Everything else of [0005](./0005-importing.md) still holds: valid rows are applied in one
  transaction, even when others are rejected; a person's names come from their newest
  `source_updated_at`, the first row on a tie within a file; a new name is an `update` on the row it
  comes from only; a newer stored name is kept; the CLI exits 0 when done, 1 on a file or database
  failure and 2 on bad arguments; an import before `create-schema` fails and says to run it.

## Consequences

- Two files with the same time and different values leave whichever applied last, so the result
  depends on the order. Nothing in the data says which is right.
- The apply answer has no `waited` field.
