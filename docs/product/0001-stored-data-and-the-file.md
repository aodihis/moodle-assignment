# 0001. What the file may change in stored data

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/backend`, `apps/frontend`, `packages/db`

## Context

The brief says the database must match the file, but also that older data must never overwrite newer.
No action means delete, and nothing says what happens to stored enrolments missing from the file.

## Decision

- Newer stored data wins.
- Stored enrolments missing from the file are kept.
- The first duplicate in a file wins, even if a later one is newer, as the brief says.

## Consequences

Nothing is deleted, because deleting is hard to undo and a file may be a partial export. The database
can therefore hold more than the latest file.
