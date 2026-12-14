# oxlint rules

Copied from https://github.com/aodihis/lint-rules (`typescript/`), commit `98f25742a15af36941e13e15344aeea5ad63121e`, without the tests.
Change rules there, then copy them again.

`rules/require-any-reason.ts` exists only here. Keep it, and its line in `index.ts`, when copying.

One local patch, to keep when copying: `deepestNodeAt` in
`vendor/eslint-stylistic/padding-line-between-statements.ts` avoids a crash on `declare module`.
