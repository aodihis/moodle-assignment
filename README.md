# Enrolment Sync

A student information system exports enrolments as CSV, often with hundreds of thousands of messy
rows. This tool loads them into PostgreSQL and shows what will change before anything is written.

Upload, parse, validate, diff preview, apply. A web UI, a CLI and a small HTTP API share one import
core, in `apps/backend/src/modules/Import`. Every row is a `create`, `update`, `unchanged`, `skip` or
`conflict`, with a reason. How the brief's open points were settled is in [DECISIONS.md](DECISIONS.md).

The CSV needs nine columns, matched by name in any order: `email`, `first_name`, `last_name`,
`course_code`, `role`, `starts_at`, `ends_at`, `status` and `source_updated_at`. Dates are
`YYYY-MM-DDTHH:MM[:SS]` in Auckland time and are stored in UTC. See
[the decision](docs/product/0004-input-files.md) for the rest.

## Run

It needs only Docker.

```sh
docker compose up
```

This starts PostgreSQL, installs the dependencies, creates the tables, and serves the UI at
http://localhost:5173 and the API at http://127.0.0.1:8000. The first start installs dependencies, so
it takes longer. There is no login, so both ports are published on this machine only.

Compose does not rebuild an image that exists, so after a change under `infra/` run
`docker compose up --build`. On Linux, run `pnpm install` before the first `docker compose up` if you
also develop on the host, or Docker creates the `node_modules` folders as root.

## Configuration

| Setting | Where | Default |
|---|---|---|
| `DB_USER`, `DB_PASSWORD`, `DB_NAME` | `.env.example`, then `.env` when it exists | `sync` for each |
| Database host | `DB_HOST` in `docker-compose.yml` | `db` |
| Database port | Not a setting | 5432 |
| API address for the dev server | `API_URL`, read by Vite | `http://127.0.0.1:8000` |
| Upload size, memory and time limits | `infra/api/php.ini` | 256 MB, 128M, none |
| Ports on this machine | `docker-compose.yml` | UI 5173, API 8000, database 55432 |

Copy `.env.example` to `.env` to change the database settings; `.env` wins and is never committed.
Do not export `DB_USER`, `DB_PASSWORD` or `DB_NAME` in your shell: Compose lets them override only
PostgreSQL's copy of each, so the API would log in with a different user than the database creates.
PostgreSQL reads them only when it first creates the database, so changing them later needs
`docker compose down -v`, which deletes the data.

## Development

Monorepo managed by [moon](https://moonrepo.dev).

| Project | Path | What it is |
|---|---|---|
| `backend` | `apps/backend` | PHP 8.4, no framework |
| `frontend` | `apps/frontend` | Vite, React, TypeScript |
| `db` | `packages/db` | PHP library: PostgreSQL connection, repositories, migrations |
| `api-contract` | `packages/api-contract` | JSON Schemas and validators, shared by backend and frontend |
| `logger` | `packages/logger` | PHP library: PSR-3 logger writing JSON lines |
| `ui` | `packages/ui` | React components used by the frontend |
| `tests` | `tests` | Vitest end-to-end and integration tests |

The Docker images and their settings are in `infra/`.

```
backend  ──► db, logger
backend  ──► api-contract ◄── frontend ──► ui
```

PHP runs in Docker, so it needs no local PHP or Composer. The TypeScript projects
need moon 2.x, Node 24 and pnpm 11.

In Git Bash on Windows, run `export MSYS_NO_PATHCONV=1` before the `docker compose run` commands below that
pass an `/app` path (`composer install -d /app`, `mago`, the CLI and MCP commands), or the shell rewrites
`/app` into a Windows path.

`pnpm install` also turns on a `pre-push` git hook that runs lint, format check and tests. It needs
Docker running. Pull requests run the same checks.

```sh
pnpm install
moon run frontend:dev
moon run api-contract:test ui:test frontend:test
moon run tests:test

docker compose run --rm api composer install -d /app
docker compose run --rm api composer install
docker compose run --rm api composer test
docker compose run --rm api composer coverage
docker compose run --rm api composer typecheck
docker compose run --rm -w /app api php vendor/bin/mago lint --minimum-fail-level note apps packages apps/backend/bin/sync
docker compose run --rm -w /app api php vendor/bin/mago format --check apps packages apps/backend/bin/sync
```

## CLI

The commands need the stack to have started once (`docker compose up`), which installs the
dependencies. `import` reads a CSV and writes its valid rows in one transaction. With `--dry-run` it only says what
that would do, and changes nothing. An import needs the tables, so run `create-schema` first; a dry
run works without them. The path is read inside the container, where the repository is `/app` and the
working folder is `apps/backend`.

Imports may run at once. Only imports of the same people wait for each other. A row with the same `source_updated_at` as the stored one but other values is an update, because the file is the source of truth.

```sh
docker compose run --rm api php bin/sync import --file /app/enrolments.csv
docker compose run --rm api php bin/sync import --file /app/enrolments.csv --dry-run
docker compose run --rm api php bin/sync import --file /app/enrolments.csv --dry-run --format=json
```

`text`, the default, lists the skipped and conflicting rows, then counts each action and reason.
`json` lists every row, as `{"rows":[{"line":1,"action":"create","reason":"ok"}]}`. `create-schema`
creates the tables, and `docker compose up` already runs it.

The exit code is 0 when done, even with rejected rows, 1 on a file or database failure and 2 on bad
arguments. Errors go to standard error, so `--format=json` output stays exact.

## MCP server

An MCP server over stdio, built on the official PHP SDK (`mcp/sdk`). A client starts it inside the
running `api` container, so each `path` is read there (the repository is mounted at `/app`). It has two
tools, and each takes a `path`:

- `preview_import` changes nothing. It returns the row counts by action and reason, and a `token`.
- `apply_import` takes the `path` and that `token`. It refuses without a token from a preview of the
  same file, if the file has changed since, or if the data changed since the preview.

With `docker compose up` running, from the repository root, for Claude Code: `claude mcp add enrolment-sync -- docker compose exec -T api php -c /usr/local/etc/api.ini /app/apps/backend/bin/mcp`.
In Git Bash on Windows, set `MSYS_NO_PATHCONV=1` first, or the shell rewrites `/app`. Like the rest of the API it has no login.

## Web UI

`docker compose up` serves it at http://localhost:5173. To work on it with hot reload, run Vite on the host instead:

```sh
docker compose up -d --wait api
moon run frontend:dev
```

Open the address Vite prints. Upload a CSV, review the counts and rows, then apply. The dev server
passes `/api` on to the API at `127.0.0.1:8000`, or at `API_URL` when it is set.

## Tests

```sh
docker compose run --rm api composer test                       # PHPUnit; `composer coverage` fails below 90%
docker compose run --rm api composer test -- --group volume     # 200,000 rows at 128M, skipped otherwise
moon run api-contract:test ui:test frontend:test                # Vitest
moon run tests:test                                             # end-to-end, below
```

What the tests prove:

| Behaviour | Test |
|---|---|
| Importing the same file twice changes nothing | `ImportApplyTest::testChangesNothingWhenTheSameFileIsImportedAgain` |
| Older data never replaces newer | `ImportApplyTest::testNeverReplacesNewerDataWithOlder` |
| Two imports at once leave correct data | `ImportApplyTest::testRunsImportsStartedAtOnceOneAfterTheOther`, `testKeepsOtherWritersOutUntilAnImportHasWritten` |
| A 200,000 row file imports at `memory_limit=128M` | `ImportLargeFileTest` (the `volume` group) |
| A dry run changes nothing and works on an empty database | `ImportDryRunTest::testJudgesRowsWithinTheFileOnADatabaseWithoutTables`, `testStagesMoreRowsThanOneBatchAndStoresNothing` |
| A web apply writes only what was previewed | `ImportApiApplyTest::testAppliesNothingAndShowsTheNewDiffWhenTheDataChanged`, and the end-to-end test "writes nothing when the data changed since the preview" |
| The flow in a browser, from upload to `rejects.csv` | `tests/e2e/import.test.ts` |

## End-to-end tests

`moon run tests:test` drives the UI in Chromium against a real API, on an empty database `sync_e2e` of
its own. It needs Docker running and ports 8001 and 5174 free, and leaves screenshots and videos in
`tests/e2e/output/`.

```sh
pnpm --filter @app/tests exec playwright install chromium
moon run tests:test
```

## HTTP API

```sh
docker compose up -d --wait api
curl -F file=@enrolments.csv http://127.0.0.1:8000/api/imports
```

| Request | Does |
|---|---|
| `POST /api/imports` | Takes a CSV as the multipart field `file`, keeps its rows and returns an `id` with counts. Imports nothing |
| `GET /api/imports/{id}` | The `id`, `revision`, counts and whether it was `applied`, shaped as the upload's answer |
| `GET /api/imports/{id}/rows` | 50 rows a page, filtered by `action`, `reason` and `page`. Updates show old and new values |
| `POST /api/imports/{id}/apply?revision=` | Imports, and returns counts of what was written and skipped. `revision` is the one of the preview that was reviewed. If any row would now do something else, or the revision is old, imports nothing and answers 409 `data_changed`, shaped as `imports/changed`. A second apply answers 409 `already_applied` |
| `GET /api/imports/{id}/rejects.csv` | The invalid and conflict rows, with `line`, `reason` and the file's columns |

Request and response shapes are the `imports/` schemas in `packages/api-contract`. Errors follow
`errors/error-response`; without the tables every import request answers 503. Uploads are limited to
256 MB.

## Database

PostgreSQL runs in Docker, on host port 55432. Containers reach it at `db:5432`. Migrations use
Doctrine Migrations, live in `packages/db/migrations`, and run through the backend:

```sh
docker compose run --rm api php bin/migrations.php migrations:generate
docker compose run --rm api php bin/migrations.php migrations:migrate
docker compose run --rm api php bin/migrations.php migrations:status
```

`create-schema` runs the pending migrations and is safe to repeat. `migrations:migrate prev` reverts the last one. The `vendor/` folders are kept in Docker
volumes.

## Docs

Read [docs/rules](docs/rules) before changing code. Decisions are in [docs/decision](docs/decision)
(engineering) and [docs/product](docs/product) (product). See [docs](docs/README.md).

```sh
moon run :lint :format-check :typecheck   # must pass before committing
```

## Validation contracts

`packages/api-contract` is the single source of truth.

| Path | Content |
|---|---|
| `schemas/` | JSON Schema 2020-12. `common/` holds reusable fragments |
| `messages.json` | Error message per schema keyword, used by both languages |
| `fixtures/` | Input and expected errors, run by both test suites |
| `src/` | TypeScript validator (Ajv) and generated types |
| `php/` | PHP validator (opis/json-schema) |

Both validators return the same errors, each as `{ path, keyword, message }`, where `path` is a JSON Pointer.

```ts
const result = validate('examples/create-example.request', data);
if (result.valid) result.data.email; // typed
else result.errors;
```

```php
$errors = (new SchemaValidator())->validate('examples/create-example.request', $data);
// or assertValid(), which throws ValidationException
```

To add a schema:

1. Create `schemas/<area>/<name>.schema.json` with `"$id": "https://contracts.local/<area>/<name>.schema.json"`. A `title` gives it a TypeScript type.
2. Run `moon run api-contract:generate` and commit the result.
3. Add cases to `fixtures/`.

In PHP, pass objects decoded without the associative flag: `json_decode($json)`.

The `examples/` schemas only serve the snippets above. The import's are in `imports/`.

## Shared packages

```php
$connection = App\Db\Connection::create($host, $database, $user, $password);
(new App\Logger\JsonLogger())->info('Started', ['id' => 1]); // to stderr
```

```tsx
import { Button } from '@app/ui';
```

`db` takes its config as arguments and does not read the environment. Tailwind scans `ui` through the `@source` line in `apps/frontend/src/styles/index.css`.
