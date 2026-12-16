# Tooling rules

Run the gate before committing. All of it must pass.

TypeScript:

```sh
pnpm install
moon run :lint :format-check :typecheck --query "language=typescript"
```

PHP, in Docker:

```sh
docker compose run --rm api composer install -d /app
docker compose run --rm api composer install
docker compose run --rm api composer typecheck
docker compose run --rm api composer coverage
docker compose run --rm -w /app api php vendor/bin/mago lint --minimum-fail-level note apps packages apps/backend/bin/sync apps/backend/bin/mcp
docker compose run --rm -w /app api php vendor/bin/mago format --check apps packages apps/backend/bin/sync apps/backend/bin/mcp
```

- `.githooks/pre-push` runs lint, format check and the tests with coverage before a push, and
  `.github/workflows/checks.yml` runs the same script on every pull request. Nothing runs on commit.
  Type checks are not part of it. `pnpm install` turns the hook on.
- To fix formatting: `moon run :format --query "language=typescript"`, and for PHP the Mago
  command above without `--check`.
- Mago only finds `*.php` files, so `apps/backend/bin/sync` and `apps/backend/bin/mcp` are named explicitly.
- Task names are the same everywhere: `dev`, `build`, `test`, `lint`, `format`, `typecheck`.
- Give tasks `inputs` and `outputs` so caching is correct.
- A new project sets `language` in `moon.yml` to inherit `lint` and `format`. A TypeScript one adds its own `typecheck`.
- PHP, Composer and migrations run only in the `api` container, never with a local PHP.
- In Git Bash on Windows, `export MSYS_NO_PATHCONV=1` first, or `/app` in the PHP commands above becomes a Windows path and they fail.
- `.env` is never committed; commit `.env.example`.
