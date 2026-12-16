import { defineConfig } from 'vitest/config';

/** The end-to-end and integration tests share one API port, one container and one database. */
export default defineConfig({
  test: {
    passWithNoTests: true,
    fileParallelism: false,
  },
});
