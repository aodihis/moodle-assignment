# 0014. Apply locks the people it writes, not the import

- Status: Accepted
- Date: 2026-12-16
- Affects: `apps/backend`, `packages/db`

## Context

[0009](./0009-apply-only-what-was-previewed.md) made every apply take one lock, so that no one could
write between classifying and saving. Applies of files with different people waited for nothing, and
[product 0008](../product/0008-imports-at-once.md) lets imports run at once.

## Decision

- An apply takes a PostgreSQL advisory lock for each person in its file, before it classifies, and
  holds them until its transaction ends. A person maps to one of 256 locks by a hash of their email.
  The locks are taken one statement each, from the lowest to the highest, so that two applies cannot
  wait for each other. A single statement over all of them would not promise that order. A file takes
  at most 256, which the lock table can hold.
- A preview and a dry run take none. They only read.
- Applying a preview first stages its rows and takes the locks, then checks `already_applied`, so that
  two applies of one preview at once give one write and one 409.
- The CLI takes the locks after staging the file and before classifying it, in the same way.
- Classifying after the locks sees what any earlier apply of the same people committed, so a row
  older than the stored one, or tied with it, is skipped. Nothing in `people` or `enrolments` is
  locked as a table.
- A tie on a person's names, with the same time and other names, keeps the stored names. The row is
  not skipped for it: its enrolment is still written, and its reason stays `ok`.
- Everything else of 0009 still holds: a request naming an older revision, or a classification that
  differs from the preview, writes nothing and answers 409 `data_changed`.

## Consequences

- Two people that share a lock wait for each other. That costs time, never correctness.
- A write made directly in the database, outside an import, is no longer kept out. Such a write
  between classifying and saving can be overwritten by an apply.
- An import of one very large file still holds most of the 256 locks, so another large file waits.
