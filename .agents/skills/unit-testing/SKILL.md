---
name: unit-testing
description: Use when writing or changing unit tests in apps/backend, apps/frontend or packages. Covers Vitest and PHPUnit, testing a flow by mocking collaborators and asserting which functions were called and with what, and test doubles (stubs, spies, mocks, fakes). Use together with the test-audit skill.
---

# Unit Testing

A unit test runs one unit of behavior with its collaborators replaced by test doubles. It proves two things: the unit returns or produces the right result, and it drives its collaborators correctly. Follow [test-audit](../test-audit/SKILL.md) before adding any test.

## Check the tooling first

Read `moon.yml` in the project you are changing before relying on the details below.

- `api-contract`: Vitest, in `packages/api-contract/tests/`. Run with `moon run api-contract:test`.
- `backend`: PHPUnit, in `apps/backend/tests/`. Run with `moon run backend:test`, inside a PHP 8.4 environment.
- `frontend` and `ui`: Vitest, in each project's `tests/` folder. Run with `moon run frontend:test ui:test`. Tests render to HTML with `react-dom/server`; a `frontend` test that submits or clicks uses `jsdom` and `@testing-library/react`.
- `fixtures/` in `api-contract` is run by both suites. Add contract cases there, not to one suite.
- `db` and `logger` have no test runner. The backend suite tests their PHP. Ask before adding one.

## Testing a flow with mocks

This style is called **interaction testing**, or **behavior verification**. The test asserts that the unit called its collaborators correctly, using test doubles:

- **Stub:** returns canned data so the unit can run. It is not asserted on.
- **Spy:** wraps a real or fake function and records calls. Assert on the calls afterward.
- **Mock:** a spy with preprogrammed expectations about how it is called.
- **Fake:** a working lightweight implementation, such as an in-memory repository.

With Vitest these are `vi.fn()`, `vi.spyOn()` and `vi.mock()`.

### When to use it

Use interaction tests where the unit's job is to coordinate: a service calling a repository and a queue, a router handler calling a service, an agent tool calling the database. The collaborator call is the observable outcome.

For pure functions, assert the returned value. Do not mock anything.

### How to write one

1. **Arrange.** Replace the collaborators at the module boundary with `vi.mock`, such as the database, a mailer or an HTTP client. When a function already takes a collaborator as an argument, pass a double instead. Unit tests make no network, database or LLM calls.
2. **Act.** Call the unit once through its public interface.
3. **Assert the result.** Check the return value or the thrown error first.
4. **Assert the interactions that matter.** Check that each collaborator was called, the arguments it received, how many times, and the order when order is part of the contract.
5. **Assert what must not happen.** On a failure path, check that the follow-up calls were not made, for example that no job was enqueued after the write failed.

```ts
it("enqueues one run-agent job after saving the email", async () => {
  const saveEmail = vi.fn().mockResolvedValue({ id: "email-1" });
  const enqueue = vi.fn().mockResolvedValue(undefined);

  const result = await receiveEmail({ saveEmail, enqueue }, { subject: "Hello" });

  expect(result).toEqual({ id: "email-1" });
  expect(saveEmail).toHaveBeenCalledExactlyOnceWith({ subject: "Hello" });
  expect(enqueue).toHaveBeenCalledExactlyOnceWith("run-agent", { emailId: "email-1" });
});

it("does not enqueue when saving fails", async () => {
  const saveEmail = vi.fn().mockRejectedValue(new Error("db down"));
  const enqueue = vi.fn();

  await expect(receiveEmail({ saveEmail, enqueue }, { subject: "Hello" })).rejects.toThrow(
    "db down",
  );
  expect(enqueue).not.toHaveBeenCalled();
});
```

### Keep interaction tests honest

- Assert calls that are part of the contract, such as a write, a publish or an external request. Do not assert incidental calls such as logging or internal helpers.
- Do not mock the unit under test, and do not mock what you are asserting on.
- A mock must not reimplement the behavior being tested. If setting up the double takes more logic than the unit has, use a fake or move the test up a boundary.
- Mock at the boundary you own: the repository, the queue client, the HTTP client. Do not mock the language, the standard library or a pure helper.
- Reset doubles between tests. Do not let call counts leak across tests.
- Prefer one behavior per test and a name that states it.
- Use `toHaveBeenCalledExactlyOnceWith` or an explicit call count when "exactly once" matters. `toHaveBeenCalled` alone is too weak.

## Where tests live

- TypeScript: `name.test.ts` in the package's `tests/` folder, following `api-contract`.
- PHP: `NameTest.php` in `apps/backend/tests/`, under the `App\Tests\` namespace.
- In PHPUnit, use `createStub` for a stub and `createMock` with `expects()` for an interaction.
- Test a flow that needs a real database as an integration test, not with mocks.

## Coverage

PHP and TypeScript must each keep at least 90% line coverage. The commands and exclusions are in the [testing rules](../../../docs/rules/testing.md). Do not change the threshold without asking. Coverage does not justify a test: each one still has to pass the [authoring gate](../test-audit/SKILL.md#authoring-gate).

## Before finishing

- Run the tests of the project you changed and report the result.
- Run `moon run :lint :format-check :typecheck`. All must pass.
- Report anything you skipped or could not run.
