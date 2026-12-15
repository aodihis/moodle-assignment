# 0002. What identifies an enrolment and a person

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/backend`, `apps/frontend`, `packages/db`

## Context

Rows carry no unique ID.

## Decision

- An enrolment is identified by email and course code, so a changed role is an update.
- A person is identified by email.
- The same `source_updated_at` as stored with different values is an update, because the file is the
  source of truth.
- A newer `source_updated_at` with otherwise equal values is an update.
- A change to only the person's name is an update.

## Consequences

A changed email looks like a new person, and a changed course code like a new enrolment. The old
enrolment stays, because nothing in the file says which one the row replaces.
