# Coding style

The lint and format tasks enforce most of this. Do not change their config to make code pass.

## Both languages

- No line comments. Describe a function, class or file with a doc comment.
- Keep doc comments short, and do not put them on variables or properties.
- Separate logical groups with blank lines.

## PHP

- PSR-12, applied by the formatter.
- `declare(strict_types=1)` in every file.
- No global state: no `global`, `static` variables or static properties.

## TypeScript

- Strict mode on. Every `tsconfig.json` extends `tsconfig.base.json`.
- No `any` without a reason on the line above it:

```ts
// oxlint-disable-next-line typescript/no-explicit-any -- the library types this callback as any
```
