# Testing rules

- `moon run api-contract:test` runs Vitest.
- `docker compose run --rm api composer test` runs PHPUnit.
- `moon run tests:test` runs Vitest on `tests/`: end-to-end tests in `tests/e2e/`, integration tests that span projects in `tests/integration/`. Tests of one project stay in that project.
- A behaviour change comes with a test.
- Contract cases go in `packages/api-contract/fixtures/`, which both suites run.
- `frontend`, `ui`, `db` and `logger` have no test runner yet.
- No coverage threshold.
