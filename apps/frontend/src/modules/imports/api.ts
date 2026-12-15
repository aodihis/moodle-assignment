import { type SchemaName, type SchemaTypes, validate } from '@app/api-contract';

/** An apply refused because the preview has moved on to another revision. */
export class DataChanged extends Error {
  constructor(
    message: string,
    readonly revision: number,
  ) {
    super(message);
  }
}

/** Calls the API, and throws the server's message when it refuses. */
async function request<N extends SchemaName>(
  schema: N,
  url: string,
  init?: RequestInit,
): Promise<SchemaTypes[N]> {
  const response = await fetch(url, init);
  const body: unknown = await response.json().catch(() => null);
  const answer = validate(schema, body);

  if (response.ok && answer.valid) return answer.data;

  const refused = validate('errors/error-response', body);

  if (refused.valid) throw new Error(refused.data.error.message);

  const changed = validate('imports/changed', body);

  if (changed.valid) throw new DataChanged(changed.data.error.message, changed.data.revision);

  throw new Error(`The server gave no usable answer (HTTP ${response.status}).`);
}

function importUrl(id: string, resource: string) {
  return `/api/imports/${encodeURIComponent(id)}${resource}`;
}

export function uploadFile(file: File) {
  const body = new FormData();
  body.set('file', file);

  return request('imports/preview', '/api/imports', { method: 'POST', body });
}

export function getPreview(id: string) {
  return request('imports/preview', importUrl(id, ''));
}

export function getRows(id: string, search: RowsSearch) {
  const query = new URLSearchParams(
    Object.entries(search).flatMap(([name, value]) =>
      value === undefined ? [] : [[name, String(value)]],
    ),
  );

  return request('imports/rows', importUrl(id, `/rows?${query}`));
}

export function applyImport(id: string, revision: number) {
  const url = importUrl(id, `/apply?revision=${revision}`);

  return request('imports/result', url, { method: 'POST' });
}

export function rejectsUrl(id: string) {
  return importUrl(id, '/rejects.csv');
}

export type RowsSearch = Omit<SchemaTypes['imports/rows.request'], 'page'> & { page?: number };

/** Reads the filter and page from the URL. Anything the contract refuses shows every row. */
export function rowsSearch({ action, reason, page }: Record<string, unknown>): RowsSearch {
  const text = page === undefined ? undefined : String(page);
  const query = validate('imports/rows.request', { action, reason, page: text });

  if (!query.valid) return {};

  return {
    action: query.data.action,
    reason: query.data.reason,
    page: text === undefined ? undefined : Number(text),
  };
}
