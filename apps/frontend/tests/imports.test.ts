import { afterEach, describe, expect, it, vi } from 'vitest';
import { applyImport, rowsSearch, uploadFile } from '../src/modules/imports/api';
import { attempt } from '../src/modules/imports/attempt';

const id = '11111111-2222-3333-4444-555555555555';

function answerWith(response: Response) {
  const fetch = vi.fn(async (_url: string, _init?: RequestInit) => response);
  vi.stubGlobal('fetch', fetch);

  return fetch;
}

describe('import API', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('uploads the file as the multipart field the API reads', async () => {
    const fetch = answerWith(
      Response.json({ id, revision: 1, applied: false, rows: 0, counts: [] }, { status: 201 }),
    );

    await uploadFile(new File(['email'], 'enrolments.csv'));

    expect(fetch).toHaveBeenCalledExactlyOnceWith('/api/imports', {
      method: 'POST',
      body: expect.any(FormData),
    });
    const body = fetch.mock.lastCall?.[1]?.body as FormData;
    expect(body.get('file')).toHaveProperty('name', 'enrolments.csv');
  });

  it('applies the revision that was reviewed', async () => {
    const fetch = answerWith(Response.json({ rows: 0, counts: [] }));

    await expect(applyImport(id, 3)).resolves.toHaveProperty('rows', 0);
    expect(fetch).toHaveBeenCalledExactlyOnceWith(`/api/imports/${id}/apply?revision=3`, {
      method: 'POST',
    });
  });

  it('fails with the message of the server when the data changed', async () => {
    const error = { code: 'data_changed', message: 'Review it again.', details: [] };
    answerWith(
      Response.json({ error, revision: 2, revised: 1, rows: 0, counts: [] }, { status: 409 }),
    );

    await expect(applyImport(id, 1)).rejects.toThrow('Review it again.');
  });

  it('fails with the status when the answer is not from the API', async () => {
    answerWith(new Response('<html>Bad gateway</html>', { status: 502 }));

    await expect(applyImport(id, 1)).rejects.toThrow('HTTP 502');
  });

  it('shows every row when the address holds a filter the contract refuses', () => {
    expect(rowsSearch({ action: 'delete', page: 2 })).toEqual({});
  });
});

describe('attempt', () => {
  it('reports that it is running, then why it failed', async () => {
    const report = vi.fn();

    await attempt(async () => {
      throw new Error('No connection');
    }, report);

    expect(report.mock.calls).toEqual([
      [{ busy: true, error: '' }],
      [{ busy: false, error: 'No connection' }],
    ]);
  });

  it('reports a thrown value that is not an Error as text', async () => {
    const report = vi.fn();

    await attempt(async () => {
      throw 'Offline';
    }, report);

    expect(report).toHaveBeenLastCalledWith({ busy: false, error: 'Offline' });
  });
});
