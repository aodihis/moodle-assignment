# 0002. JSON Schema is the API contract

- Status: Accepted
- Date: 2026-12-14
- Affects: `packages/api-contract`, `apps/backend`, `apps/frontend`

## Context

Backend and frontend are in different languages and must agree on requests, responses and errors.

## Decision

Describe them once, as JSON Schema in `packages/api-contract`. PHP validates with opis/json-schema and
TypeScript with Ajv. Both test suites run the same fixtures.

## Consequences

- TypeScript types are generated from the schemas and committed.
- Neither app defines its own validation rules.
- A new schema keyword needs a message in `messages.json`.
