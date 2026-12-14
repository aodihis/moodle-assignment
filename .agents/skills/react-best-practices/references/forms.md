# Forms

The frontend has no form library. Validation comes from `@app/api-contract`, which the PHP backend
also uses, so both sides report the same errors.

## Schema first

- Add the request schema under `packages/api-contract/schemas/`, then run
  `moon run api-contract:generate`. Follow the steps in the Validation contracts section of
  `README.md`.
- Do not write a second schema or repeat its rules in the component.

```ts
const result = validate("examples/create-example.request", data);

if (result.valid) submit(result.data);
else setErrors(result.errors);
```

Each error is `{ path, keyword, message }`, where `path` is a JSON Pointer to the field.

## Submitting

- Handle submission in the form's submit handler, not in an effect.
- Show server validation errors on the same fields, using `path`.
- Disable the submit button while the request runs.
- Never trust client validation alone. The API validates again.
- Do not add a form library without asking.

## Accessibility

- Every input has a visible label.
- Set `aria-invalid` on an invalid input and point `aria-describedby` at its message.
