# 0008. Imports may run at once, and the earlier row wins a tie

- Status: Accepted
- Date: 2026-12-16
- Affects: `apps/backend`, `apps/frontend`, `packages/db`, `packages/api-contract`

## Context

[0005](./0005-importing.md) made an import wait while another ran. Two files with different data
waited for nothing. When two files meet on the same data, the one applied second must not undo the
newer one, and a tie on `source_updated_at` has no newer side.

## Decision

- Imports and applies may run at once. Only imports of the same people wait for each other, then run.
  Nothing says so: there is no notice, on the command line or on the page.
- A row is written only if its `source_updated_at` is newer than the stored one, whichever import
  applies first. The result lists what was written and what was skipped.
- When the times are the same, the stored row wins, so the earlier import wins. Same data is
  `unchanged`. Different data is a skip with the reason `same_time_different_data`. It is in the
  rejects, and the people's names are kept too.
- Everything else of [0005](./0005-importing.md) still holds: valid rows are applied in one
  transaction, even when others are rejected; a person's names come from their newest
  `source_updated_at`, the first row on a tie within a file; a new name is an `update` on the row it
  comes from only; a newer stored name is kept; the CLI exits 0 when done, 1 on a file or database
  failure and 2 on bad arguments; an import before `create-schema` fails and says to run it.

## Consequences

- Whoever applies first wins a tie, so the result of two files with the same time depends on the order.
  The skipped rows are listed, so nothing is lost silently.
- The apply answer has no `waited` field.
