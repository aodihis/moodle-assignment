/** @vitest-environment jsdom */

import { createMemoryHistory, createRouter, RouterProvider } from '@tanstack/react-router';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { routeTree } from '../src/routeTree.gen';

const id = '11111111-2222-3333-4444-555555555555';

const preview = {
  id,
  revision: 1,
  applied: false,
  rows: 2,
  counts: [{ action: 'create', reason: 'ok', count: 2 }],
};

const changed = {
  id,
  revision: 2,
  applied: false,
  rows: 2,
  counts: [{ action: 'skip', reason: 'stale_source', count: 2 }],
};

const rows = { revision: 1, columns: ['email'], rows: [], page: 1, size: 50, total: 0 };

/** Answers reads from the current preview, and each POST with what the test queued. */
function stubApi(...posts: Response[]) {
  const current = { preview, rows, down: false };

  const fetch = vi.fn(async (url: string, init?: RequestInit) => {
    if (init?.method === 'POST') return posts.shift() ?? Response.error();

    if (current.down) return Response.error();

    return Response.json(url.includes('/rows') ? current.rows : current.preview);
  });

  vi.stubGlobal('fetch', fetch);

  return { fetch, current };
}

function open(path: string) {
  const history = createMemoryHistory({ initialEntries: [path] });

  const router = createRouter({ routeTree, history });
  render(<RouterProvider router={router} />);

  return router;
}

describe('pages', () => {
  beforeEach(() => vi.stubGlobal('scrollTo', vi.fn()));

  afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
  });

  it('opens the preview of an uploaded file', async () => {
    const { fetch } = stubApi(Response.json(preview, { status: 201 }));
    open('/');

    fireEvent.submit((await screen.findByLabelText('CSV file')).closest('form') as HTMLFormElement);

    expect(await screen.findByText('create ok: 2')).toBeDefined();
    expect(fetch).toHaveBeenCalledWith('/api/imports', expect.objectContaining({ method: 'POST' }));
  });

  it('shows the name of the chosen file, and none once the choice is cleared', async () => {
    stubApi();
    open('/');
    const input = (await screen.findByLabelText('CSV file')) as HTMLInputElement;

    fireEvent.change(input, { target: { files: [new File(['x'], 'people.csv')] } });
    expect(await screen.findByText('people.csv')).toBeDefined();

    fireEvent.change(input, { target: { files: [] } });
    expect(await screen.findByText('No file chosen')).toBeDefined();
  });

  it('says why an upload was refused', async () => {
    const error = { code: 'invalid_file', message: 'A column is missing.', details: [] };
    stubApi(Response.json({ error }, { status: 422 }));
    open('/');

    fireEvent.submit((await screen.findByLabelText('CSV file')).closest('form') as HTMLFormElement);

    expect((await screen.findByRole('alert')).textContent).toBe('A column is missing.');
  });

  it('applies the preview and shows the result', async () => {
    stubApi(Response.json({ rows: 2, counts: preview.counts }));
    open(`/imports/${id}`);

    fireEvent.click(await screen.findByRole('button', { name: 'Apply' }));

    expect(await screen.findByText('Import applied')).toBeDefined();
    expect(screen.queryByRole('button', { name: 'Apply' })).toBeNull();
  });

  it('reloads a preview whose data changed, and applies the new revision', async () => {
    const error = { code: 'data_changed', message: 'Review it again.', details: [] };

    const { fetch, current } = stubApi(
      Response.json(
        { error, revision: 2, revised: 2, rows: 2, counts: changed.counts },
        { status: 409 },
      ),
      Response.json({ rows: 2, counts: changed.counts }),
    );

    open(`/imports/${id}`);
    const apply = await screen.findByRole('button', { name: 'Apply' });
    current.preview = changed;
    current.rows = { ...rows, revision: 2 };

    fireEvent.click(apply);

    expect(await screen.findByText('skip stale_source: 2')).toBeDefined();
    expect((await screen.findByRole('alert')).textContent).toBe('Review it again.');
    fireEvent.click(await screen.findByRole('button', { name: 'Apply' }));
    expect(await screen.findByText('Import applied')).toBeDefined();
    expect(fetch).toHaveBeenCalledWith(`/api/imports/${id}/apply?revision=2`, { method: 'POST' });
  });

  it('keeps the revision first shown when a later load has a newer one', async () => {
    const { fetch, current } = stubApi(Response.json({}, { status: 500 }));
    open(`/imports/${id}`);
    await screen.findByRole('button', { name: 'Apply' });
    current.preview = changed;
    current.rows = { ...rows, revision: 2 };

    fireEvent.click(screen.getByText('create ok: 2'));
    await screen.findByText('skip stale_source: 2');
    fireEvent.click(screen.getByRole('button', { name: 'Apply' }));

    await screen.findByRole('alert');
    expect(fetch).toHaveBeenCalledWith(`/api/imports/${id}/apply?revision=1`, { method: 'POST' });
  });

  it('offers no apply for an import that was already applied', async () => {
    const { current } = stubApi();
    current.preview = { ...preview, applied: true };

    open(`/imports/${id}`);

    expect(await screen.findByText('Import applied')).toBeDefined();
    expect(screen.queryByRole('button', { name: 'Apply' })).toBeNull();
  });

  it('keeps the result when the API stops answering reads', async () => {
    const { current } = stubApi(Response.json({ rows: 2, counts: preview.counts }));
    open(`/imports/${id}`);
    const apply = await screen.findByRole('button', { name: 'Apply' });
    current.down = true;

    fireEvent.click(apply);

    expect(await screen.findByText('Import applied')).toBeDefined();
  });

  it('does not carry the result of one import over to another', async () => {
    stubApi(Response.json({ rows: 2, counts: preview.counts }));
    const router = open(`/imports/${id}`);
    fireEvent.click(await screen.findByRole('button', { name: 'Apply' }));
    await screen.findByText('Import applied');

    await act(() => router.navigate({ to: '/imports/$id', params: { id: id.replace('1', '9') } }));

    expect(await screen.findByRole('button', { name: 'Apply' })).toBeDefined();
  });
});
