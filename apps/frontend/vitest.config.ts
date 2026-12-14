import { defineConfig } from 'vitest/config';

/** `main.tsx` only mounts the app into the page, and the route tree is generated. */
export default defineConfig({
  test: {
    coverage: {
      enabled: true,
      include: ['src/**/*.{ts,tsx}'],
      exclude: ['src/main.tsx', 'src/routeTree.gen.ts'],
      thresholds: { lines: 90 },
    },
  },
});
