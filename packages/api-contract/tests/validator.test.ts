import { describe, expect, it } from 'vitest';
import example from '../fixtures/create-example.json' with { type: 'json' };
import importRow from '../fixtures/import-row.json' with { type: 'json' };
import rowsQuery from '../fixtures/import-rows-query.json' with { type: 'json' };
import { validate, type SchemaName } from '../src';

/** The backend runs the same fixtures, so both validators must report identical errors. */
describe('contract fixtures', () => {
  it.each([...example, ...importRow, ...rowsQuery])('$name', ({ schema, data, errors }) => {
    const result = validate(schema as SchemaName, data);

    expect(result.valid ? [] : result.errors).toEqual(errors);
  });
});
