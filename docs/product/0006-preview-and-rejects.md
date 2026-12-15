# 0006. What the preview and rejects.csv show

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/backend`, `apps/frontend`

## Context

The brief asks for a preview and a `rejects.csv` without saying what they hold. What an apply writes is
[decision 0009](../decision/0009-apply-only-what-was-previewed.md).

## Decision

- A preview shows only the old and new values the import would overwrite, with times in Auckland.
- Applying the same preview twice is refused, so a repeated click is not mistaken for changed data.
- `rejects.csv` holds invalid and conflict rows: `line` and `reason`, then the original columns, so they
  line up on a row with too many or too few fields.
- Its values are untrimmed, as read from the file. Those starting with `=`, `+`, `-`, `@`, a tab or a
  carriage return are prefixed with `'`, so that a spreadsheet does not run them as formulas.

## Consequences

A rejected value that starts with one of those characters differs from the file by the prefix.
