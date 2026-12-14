# Package rules (`packages/`)

| Package        | Holds                                                |
| :------------- | :--------------------------------------------------- |
| `api-contract` | JSON Schemas and validators for PHP and TypeScript   |
| `db`           | PostgreSQL connection, repositories, migrations      |
| `logger`       | PSR-3 logger writing JSON lines                      |
| `ui`           | Generic React components                             |

- Add a package only when two apps or packages need the code.
- Packages do not read the environment. Take config as arguments.
- Change the database schema only through a migration. Do not edit one that has been merged.
- Declare dependencies in `dependsOn` in `moon.yml`.
- `api-contract` is the single source of truth for validation. See the [README](../../README.md#validation-contracts).
- Do not edit `packages/api-contract/src/generated/`. Run `moon run api-contract:generate`.
