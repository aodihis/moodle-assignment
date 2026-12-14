import { createMemoryHistory, createRouter, RouterProvider } from '@tanstack/react-router';
import { renderToString } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { routeTree } from '../src/routeTree.gen';

describe('routes', () => {
  it('shows the home page', async () => {
    const history = createMemoryHistory({ initialEntries: ['/'] });
    const router = createRouter({ routeTree, history });
    await router.load();

    expect(renderToString(<RouterProvider router={router} />)).toContain('moodle-assignment');
  });
});
