# Architecture rules

```
backend  ──► db, logger
backend  ──► api-contract ◄── frontend ──► ui
```

- `apps/` holds deployables, `packages/` shared code, `tooling/` lint rules, `infra/` Docker images and their settings, `tests/` cross-project tests.
- Apps import packages. Apps never import each other, and packages never import apps.
- Both apps are module-driven: [backend](./backend.md), [frontend](./frontend.md).
- Do the simplest thing that works. No abstraction, option or layer until a second use exists.
- Record engineering choices that are hard to reverse in [docs/decision](../decision).
