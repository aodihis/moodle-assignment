# 0003. One action and one reason per row

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/backend`, `apps/frontend`, `packages/db`

## Context

The brief's reason codes have none for an invalid `role` or `status` or a malformed row, and none for
`update`, `unchanged` or a row older than the database. A row can fail several checks.

## Decision

- Checks run in a fixed order, and the first failure is the reason.
- An invalid `role` or `status`, a malformed row (too few or too many fields, or a NUL byte) and a row
  that is not UTF-8 are `missing_field`, the nearest fit.
- A course code over 100 characters is `missing_field`, because the database key is limited.
- `update` and `unchanged` have the reason `ok`. A row older than the database is `stale_source`.
- Two `student` rows and one `teacher` row for one person and course are all conflicts.
- A repeated row older than the first copy, which is the one that counts, is `stale_source`.

## Consequences

No reason code is added, so `missing_field` also covers values that are present but unusable.
