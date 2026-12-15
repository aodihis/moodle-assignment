# 0009. A web apply writes only what was previewed

- Status: Superseded by [0014](./0014-lock-people-not-the-import.md)
- Date: 2026-12-15
- Affects: `apps/backend`, `apps/frontend`, `packages/db`, `packages/api-contract`

## Context

A web import goes upload, parse, validate, diff, apply. Data can change between the diff and the
apply, through another import or directly in the database, so applying could write something the user
never saw.

## Decision

Apply takes the import lock. A request naming an older revision than the preview's writes nothing and
is answered 409 `data_changed`; without this, a second click would apply a preview nobody had seen.

Otherwise it keeps other writers out of `people` and `enrolments`, classifies the saved rows again and
compares each one's action, reason and old and new values with the saved preview.

- Any different: write nothing, save the new result as the preview's next revision, and answer 409
  `data_changed` so the user reviews it and applies again.
- All the same as the revision named: write, and set `imports.applied_at`.
- Already applied: answer 409 `already_applied`.

There is no log of imports and no data version. Either would report a change when only unrelated data
moved, and would miss any write that did not record itself.

The CLI has no preview to compare with, so its apply is unchanged.

## Consequences

- The preview keeps every row and its old and new values, because the comparison needs them.
- Data that keeps changing can make a user review more than once.
- A history of imports, if wanted, is a separate feature.
