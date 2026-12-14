# AGENTS.md

Constraints for anyone, human or agent, changing this repository. What the code is and how to run it
is in the [README](README.md).

## Keep it simple

- Write the least code that solves the task in front of you.
- Do not add features, options, fallbacks or configuration nobody asked for.
- No abstraction, layer, interface or package until a second real use exists.
- Reuse what is already here, then the language or platform, then an installed dependency. Write new code last.
- Ask before adding a dependency.
- Do not handle cases that cannot happen. Validate input where it enters, once.
- Change only what the task needs. No drive-by refactors or renames.
- Delete dead code. Do not comment it out or keep it "for later".
- If the requirement is unclear, ask. Do not guess and build around the guess.

## Working with docs

Before changing code, read the rules for what you are touching:

| Touching                   | Read                                                 |
| :------------------------- | :--------------------------------------------------- |
| Anything                   | [architecture](docs/rules/architecture.md), [coding style](docs/rules/coding-style.md), [tooling](docs/rules/tooling.md) |
| `apps/backend`             | [backend](docs/rules/backend.md)                     |
| `apps/frontend`            | [frontend](docs/rules/frontend.md)                   |
| `packages/`                | [packages](docs/rules/packages.md)                   |
| Tests                      | [testing](docs/rules/testing.md)                     |

Also check [docs/decision](docs/decision) and [docs/product](docs/product) before changing how
something works.

- Follow accepted decisions. If one blocks you, say so and ask. Do not work around it silently.
- Update the rules and README in the same change as the behaviour they describe.
- Record a choice that is hard to reverse as a new decision. Format and numbering: [docs](docs/README.md).
- Never rewrite an accepted decision. Supersede it.
- Do not write new docs for things the code already says.

## Testing

- Test behaviour, not implementation details.
- Every bug fix comes with a test that failed before the fix. Run it first and see it fail.
- Never weaken, skip or delete a test to make it pass.

## Git

- Small commits with imperative subject lines, such as `Add course router`.
- One logical change per commit. Its tests and docs go in the same commit.
- Commit or push only when asked, except as [Pull requests](#pull-requests) says.

## Pull requests

- Open one pull request for each feature or phase, such as a task in the [plan](docs/plan.md). Commit
  and push its branch without asking. Never merge it.
- If the previous pull request is not merged, branch from its branch and use that as the base.
- Put evidence in the description: the commands run and their output, such as tests and the gate.
- For a visible change, add screenshots, or a video for a flow of several steps. Follow the
  `feature-screenshots` and `feature-video` skills.
- If evidence cannot be captured or uploaded, say why in the description.

## Before you finish

- Run the [gate](docs/rules/tooling.md) and the tests of the projects you changed. All must pass.
- Run PHP, Composer and migrations in Docker only, never with a local PHP.
- Do not change lint, format or type-check config, or suppress a rule, to get past the gate.
- Do not edit generated files: `apps/frontend/src/routeTree.gen.ts`, `packages/api-contract/src/generated/`.
- Never commit `.env` or secrets.
- Say what you did not run or could not verify.
