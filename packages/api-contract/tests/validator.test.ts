import { describe, expect, it } from 'vitest';
import fixtures from '../fixtures/create-example.json' with { type: 'json' };
import { validate, type SchemaName } from '../src';

/** The backend runs the same fixtures, so both validators must report identical errors. */
describe('contract fixtures', () => {
  it.each(fixtures)('$name', ({ schema, data, errors }) => {
    const result = validate(schema as SchemaName, data);

    expect(result.valid ? [] : result.errors).toEqual(errors);
  });
});
