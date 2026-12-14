# moodle-assignment

Monorepo managed by [moon](https://moonrepo.dev).

| Project | Path | What it is |
|---|---|---|
| `backend` | `apps/backend` | PHP 8.4, no framework. HTTP API and CLI, run in Docker |
| `frontend` | `apps/frontend` | Vite, React, TypeScript |
| `database` | `packages/database` | PHP library: connection, repositories, migrations |
| `api-contract` | `packages/api-contract` | `openapi.yaml`, shared by backend and frontend |

```
backend  ──► database
backend  ──► api-contract ◄── frontend
```

The projects are placeholders for now: each has only its `moon.yml`.

## Setup

Needs moon 2.x, Node 24, pnpm 11 and Docker. A local PHP is not used.

```sh
pnpm install
moon projects
```

## Conventions

- Apps are deployed, packages are imported. Apps never import each other.
- Declare project dependencies in `dependsOn` in `moon.yml`.
- Task names are the same everywhere: `dev`, `build`, `test`, `lint`, `format`, `typecheck`.
- Give tasks `inputs` and `outputs` so caching is correct.
- PHP and Composer commands run inside the PHP 8.4 container.
- `.env` is never committed; commit `.env.example`.

## Planned layout

### Backend

```
apps/backend/
├─ public/index.php      HTTP entry, the only web-exposed file
├─ bin/console           CLI entry for internal commands
├─ src/
│  ├─ Http/              controllers, routing, middleware
│  ├─ Console/           one class per command
│  └─ Domain/            business logic, used by Http and Console
├─ config/bootstrap.php  autoload, env and wiring for both entries
├─ tests/
└─ composer.json
```

- Commands stay thin: parse arguments, call a `Domain` service, print, return an exit code. Never expose them over HTTP.
- Run them with `docker compose exec backend php bin/console <name>`.
- PSR-4, `declare(strict_types=1)`, PHPUnit, PHPStan, PHP-CS-Fixer.

### Database package

Loaded by the backend through a Composer path repository:

```json
"repositories": [{ "type": "path", "url": "../../packages/database" }],
"require": { "php": "~8.4.0", "app/database": "@dev" }
```

- It holds persistence only. Business rules stay in the backend.
- It receives config as arguments and does not read `.env`.
- Docker: the build context must be the repo root, and the container needs `apps/backend` and `packages/` in the same relative layout, or the Composer symlink breaks.

### API contract

`openapi.yaml` is the source of truth.

- Frontend: generate types with `openapi-typescript`.
- Backend: small hand-written DTOs, and tests that validate requests and responses against the spec (`league/openapi-psr7-validator`).

### Frontend

`src/app/`, `src/features/<name>/`, `src/shared/`. In dev, Vite proxies `/api` to the backend.
