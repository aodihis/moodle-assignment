# 0012. Docker Compose runs the whole stack with no setup

- Status: Accepted
- Date: 2026-12-15
- Affects: `infra/`, `docker-compose.yml`, `.env.example`

## Context

The brief says `docker compose up` must start everything needed to run the application, and that
connection settings are configurable, never hard-coded. Under
[0011](./0011-compose-runs-the-whole-stack.md) a fresh clone stopped until `.env.example` was copied.

## Decision

- Images and their settings are in `infra/`, one folder per service. `docker-compose.yml` stays at the
  root.
- Each image's start command installs dependencies, because the repository is mounted and not copied.
  The `api` one also runs `create-schema`, so no other step is needed.
- Compose gives the containers the database settings from `.env.example`, then from `.env` when it
  exists. There are no defaults in `docker-compose.yml`.

## Consequences

- The first start needs the network and takes longer.
- Starting `api` applies pending migrations.
- A change under `infra/` needs `docker compose up --build`.
- `.env.example` is used as it is, so it holds working local values and never a secret.
