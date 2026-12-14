import type { ErrorObject, ValidateFunction } from 'ajv';
import { Ajv2020 } from 'ajv/dist/2020.js';
import addFormats from 'ajv-formats';
import messages from '../messages.json' with { type: 'json' };
import { schemas, type SchemaTypes } from './generated';

export type SchemaName = keyof SchemaTypes;

export interface ValidationError {
  /** JSON Pointer to the invalid value, "" for the root. */
  path: string;
  keyword: string;
  message: string;
}

export type ValidationResult<T> =
  | { valid: true; data: T }
  | { valid: false; errors: ValidationError[] };

const ajv = new Ajv2020({ allErrors: true, schemas });
addFormats(ajv);

const escapePointer = (segment: string) => segment.replaceAll('~', '~0').replaceAll('/', '~1');

function normalize({ keyword, instancePath, params }: ErrorObject): ValidationError {
  let path = instancePath;
  if (keyword === 'required') path += `/${escapePointer(params.missingProperty)}`;
  if (keyword === 'additionalProperties') path += `/${escapePointer(params.additionalProperty)}`;

  const templates: Record<string, string> = messages;
  const message = (templates[keyword] ?? messages.default).replace(
    /\{(\w+)\}/g,
    (_, key: string) => String(params[key]),
  );

  return { path, keyword, message };
}

// Plain code-unit order, so PHP and TypeScript sort errors the same way.
const compare = (a: string, b: string) => (a < b ? -1 : a > b ? 1 : 0);

export function validate<N extends SchemaName>(
  name: N,
  data: unknown,
): ValidationResult<SchemaTypes[N]> {
  const check = ajv.getSchema(`https://contracts.local/${name}.schema.json`) as
    | ValidateFunction<SchemaTypes[N]>
    | undefined;
  if (!check) throw new Error(`Unknown schema "${name}"`);

  if (check(data)) return { valid: true, data };

  const errors = (check.errors ?? [])
    .map(normalize)
    .sort((a, b) => compare(a.path, b.path) || compare(a.keyword, b.keyword));

  return { valid: false, errors };
}
