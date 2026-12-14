# Backend rules (`apps/backend`)

PHP 8.4, no framework. Layout:

```
src/modules/<ModuleName>/
  Router.php
  Schema.php
  Service.php
```

- `Router.php`: HTTP only. Validates the input, calls the service, returns JSON.
- `Schema.php`: the module's input. Names the `api-contract` schema and builds typed data from it. Never restates its rules.
- `Service.php`: business logic. Takes and returns plain values, with no HTTP types.
- Add another file only when one of these has clearly more than one job.
- A module may use another module's `Service`, never its `Router` or `Schema`.
- `src/Helpers/` holds stateless conversions that are not tied to a module.
- Database access goes through repositories in `packages/db`, called from services only.
  Repositories use the Doctrine DBAL connection. No ORM.
- Log with `App\Logger\JsonLogger`. Never log secrets or whole request bodies.
- Read the environment in the entry point only, and pass values down.
- Folder and namespace match: `src/modules/Course/` is `App\Modules\Course`.
- PSR-12, `declare(strict_types=1)` in every file, no global state.
