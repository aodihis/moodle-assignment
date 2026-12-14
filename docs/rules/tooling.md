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
docker compose run --rm -w /app api php vendor/bin/mago lint --minimum-fail-level note apps packages apps/backend/bin/sync
docker compose run --rm -w /app api php vendor/bin/mago format --check apps packages apps/backend/bin/sync
```

- To fix formatting: `moon run :format --query "language=typescript"`, and for PHP the Mago
  command above without `--check`.
- Mago only finds `*.php` files, so `apps/backend/bin/sync` is named explicitly.
- Task names are the same everywhere: `dev`, `build`, `test`, `lint`, `format`, `typecheck`.
- Give tasks `inputs` and `outputs` so caching is correct.
- A new project sets `language` in `moon.yml` to inherit `lint` and `format`. A TypeScript one adds its own `typecheck`.
- PHP, Composer and migrations run only in the `api` container, never with a local PHP.
- `.env` is never committed; commit `.env.example`.
