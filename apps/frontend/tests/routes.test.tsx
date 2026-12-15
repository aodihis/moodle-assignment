import { createMemoryHistory, createRouter, RouterProvider } from '@tanstack/react-router';
import { renderToString } from 'react-dom/server';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { routeTree } from '../src/routeTree.gen';

const id = '11111111-2222-3333-4444-555555555555';

const preview = {
  id,
  revision: 1,
  applied: false,
  rows: 120,
  counts: [{ action: 'update', reason: 'ok', count: 120 }],
};

const page = {
  revision: 1,
  columns: ['email', 'role'],
  rows: [
    {
      line: 51,
      action: 'update',
      reason: 'ok',
      cells: ['ada@example.com', 'teacher'],
      changes: { role: { old: 'student', new: 'teacher' } },
    },
  ],
  page: 2,
  size: 50,
  total: 120,
};

/** Answers the two requests of the preview page, and records what was asked. */
function stubApi() {
  const fetch = vi.fn(async (url: string) => Response.json(url.includes('/rows') ? page : preview));
  vi.stubGlobal('fetch', fetch);

  return fetch;
}

/** Renders a page to HTML, without the comments React puts between text nodes. */
async function render(path: string) {
  const history = createMemoryHistory({ initialEntries: [path] });
  const router = createRouter({ routeTree, history });
  await router.load();

  return renderToString(<RouterProvider router={router} />).replaceAll('<!-- -->', '');
}

describe('routes', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('asks for a file on the home page', async () => {
    expect(await render('/')).toContain('type="file"');
  });

  it('shows the counts, the old and new values and the reject download of a preview', async () => {
    stubApi();

    const html = await render(`/imports/${id}`);

    expect(html).toContain('update ok: 120');
    expect(html).toContain('student</del> → teacher');
    expect(html).toContain('ada@example.com');
    expect(html).toContain(`href="/api/imports/${id}/rejects.csv"`);
  });

  it('shows only the columns an import reads', async () => {
    const withNotes = {
      ...page,
      columns: ['email', 'notes', 'role'],
      rows: [{ ...page.rows[0], cells: ['ada@example.com', 'call her', 'teacher'] }],
    };

    vi.stubGlobal(
      'fetch',
      vi.fn(async (url: string) => Response.json(url.includes('/rows') ? withNotes : preview)),
    );

    const html = await render(`/imports/${id}`);

    expect(html).toContain('ada@example.com');
    expect(html).not.toContain('notes');
    expect(html).not.toContain('call her');
  });

  it('shows every cell of a row that does not match the header', async () => {
    const misaligned = {
      ...page,
      columns: ['email', 'notes', 'role'],
      rows: [{ ...page.rows[0], cells: ['ada@example.com', 'call', 'her', 'teacher'] }],
    };

    vi.stubGlobal(
      'fetch',
      vi.fn(async (url: string) => Response.json(url.includes('/rows') ? misaligned : preview)),
    );

    const html = await render(`/imports/${id}`);

    expect(html).toContain('>call<');
    expect(html).toContain('>her<');
  });

  it('asks for the filter and page of the address, and links to the pages beside it', async () => {
    const fetch = stubApi();

    const html = await render(`/imports/${id}?action=update&page=2`);

    expect(fetch).toHaveBeenCalledWith(`/api/imports/${id}/rows?action=update&page=2`, undefined);
    expect(html).toContain('Rows 51–51 of 120');
    expect(html).toContain('action=update&amp;page=1');
    expect(html).toContain('action=update&amp;page=3');
  });

  it('shows every row for an address the contract refuses', async () => {
    const fetch = stubApi();

    await render(`/imports/${id}?action=delete&utm_source=mail`);

    expect(fetch).toHaveBeenCalledWith(`/api/imports/${id}/rows?`, undefined);
  });

  it('shows why a preview cannot be loaded', async () => {
    const error = { code: 'not_found', message: 'There is no such import.', details: [] };
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => Response.json({ error }, { status: 404 })),
    );

    expect(await render(`/imports/${id}`)).toContain('There is no such import.');
  });
});
