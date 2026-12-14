# Tooling rules

Run the gate before committing. All of it must pass.

```sh
pnpm install
composer install
moon run :lint :format-check :typecheck
```

- `moon run :format` fixes formatting.
- Task names are the same everywhere: `dev`, `build`, `test`, `lint`, `format`, `typecheck`.
- Give tasks `inputs` and `outputs` so caching is correct.
- A new project sets `language` in `moon.yml` to inherit `lint` and `format`. A TypeScript one adds its own `typecheck`.
- PHP and Composer commands run inside the PHP 8.4 container.
- `.env` is never committed; commit `.env.example`.
