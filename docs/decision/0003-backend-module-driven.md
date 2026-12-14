# 0003. Backend is module-driven

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/backend`

## Context

We want everything about a feature in one place, without a framework.

## Decision

Group code by feature under `apps/backend/src/modules/<ModuleName>/`, with `Router.php`, `Schema.php`
and `Service.php`. See [backend rules](../rules/backend.md).

## Consequences

- Adding a feature means adding one folder.
- Module folders are PascalCase, because they are part of the PHP namespace `App\Modules\<ModuleName>`.
