# Docs

| Folder      | What goes here                                                  |
| :---------- | :-------------------------------------------------------------- |
| `decision/` | Engineering decisions. One file each: `NNNN-meaningful-name.md` |
| `product/`  | Product decisions. Same format                                  |
| `rules/`    | Constraints and how to work in this codebase                    |

`decision/` and `product/` are the record. The root [DECISIONS.md](../DECISIONS.md) summarises them for
reviewers, so a decision written there is recorded here in the same change.

## Decision format

```md
# NNNN. Title

- Status: Accepted | Rejected | Deprecated | Superseded by [NNNN](./NNNN-name.md)
- Date: YYYY-MM-DD
- Affects: apps/backend, packages/db, ...

## Context

## Decision

## Consequences
```

## Writing

- Number decisions in order, per folder. Never reuse or renumber.
- Never change the meaning of an accepted decision. Write a new one and mark the old one `Superseded`.
- Add a decision when a choice is hard to reverse or someone will ask "why?". Skip it for small things.
- Keep rules short, current and enforceable. Update them in the same change as the behaviour.
