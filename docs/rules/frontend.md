# Frontend rules (`apps/frontend`)

Vite, React, TanStack Router, Tailwind CSS. Layout:

```
src/routes/               pages
src/modules/<module-name>/
  components/             reusable components
  hooks/                  reusable hooks
  types.ts
```

- Pages and layouts go in `src/routes/`.
- `components/` and `hooks/` hold reused code only. Single-use code stays in its route file.
- Create a folder or `types.ts` when the first file needs it.
- Generic, app-agnostic components go in `packages/ui` and are imported from `@app/ui`.
- Request and response types come from `@app/api-contract`, not from `types.ts`.
- Validate with `validate()` from `@app/api-contract`.
- Style with Tailwind classes.
- Do not edit `src/routeTree.gen.ts`.
