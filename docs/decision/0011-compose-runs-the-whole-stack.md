# 0011. Docker Compose runs the whole stack

- Status: Superseded by [0012](./0012-compose-needs-no-setup.md)
- Date: 2026-12-15
- Affects: `infra/`, `docker-compose.yml`

## Context

`docker compose up` must start the database, schema, API and UI from a fresh clone, which has no
dependencies and an empty database.

## Decision

- Images and their settings are in `infra/`, one folder per service. `docker-compose.yml` stays at the
  root.
- Each image's start command installs dependencies, because the repository is mounted and not copied.
  The `api` one also runs `create-schema`, so no other step is needed.
- The database user, password and name come from `.env`, copied from `.env.example`. There are no
  defaults in `docker-compose.yml`.

## Consequences

- The first start needs the network and takes longer.
- Starting `api` applies pending migrations.
- A change under `infra/` needs `docker compose up --build`.
