# Testing rules

- `moon run api-contract:test ui:test frontend:test` runs Vitest and fails below 90% line coverage.
- `docker compose run --rm api composer test` runs PHPUnit.
- PHPUnit skips the `volume` group, the 200,000 row import at 128M. Run it with `docker compose run --rm api composer test -- --group volume`, after changing how an import reads, stages or reports rows.
- `moon run tests:test` runs Vitest on `tests/`: end-to-end tests in `tests/e2e/`, integration tests that span projects in `tests/integration/`. Tests of one project stay in that project.
- Tests in `tests/e2e/` drive the UI with Playwright and need Docker. They write screenshots and videos to `tests/e2e/output/`, which is the evidence for a pull request. The push hook does not run them.
- A behaviour change comes with a test.
- Contract cases go in `packages/api-contract/fixtures/`, which both suites run.
- `frontend` and `ui` tests render to HTML with `react-dom/server`. A `frontend` test that submits or clicks asks for `jsdom` in its file and uses `@testing-library/react`.
- `db` and `logger` have no test runner. The backend suite tests the PHP of `db`, `logger` and `api-contract`.
- `docker compose run --rm api composer coverage` must pass: at least 90% of PHP lines are covered. Run `docker compose build api` first if the image predates PCOV.
- Code run in a subprocess, such as `bin/sync` or `bin/mcp` in a test, is not measured. `bin/` is outside the measurement, so keep the logic elsewhere.
- TypeScript leaves out generated files and `apps/frontend/src/main.tsx`.
