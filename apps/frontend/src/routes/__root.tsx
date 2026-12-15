import { createRootRoute, Outlet } from '@tanstack/react-router';

export const Route = createRootRoute({
  component: () => (
    <main className="mx-auto max-w-6xl p-6">
      <Outlet />
    </main>
  ),
});
