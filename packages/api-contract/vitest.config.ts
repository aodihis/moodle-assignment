import { defineConfig } from 'vitest/config';

export default defineConfig({
  test: {
    coverage: {
      enabled: true,
      include: ['src/**/*.ts'],
      exclude: ['src/generated/**'],
      thresholds: { lines: 90 },
    },
  },
});
