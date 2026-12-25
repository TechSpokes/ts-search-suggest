import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: './e2e',
  workers: 1, // tests share one WordPress database
  timeout: 90_000,
  reporter: 'list',
  outputDir: '../test-results',
  use: { baseURL: `http://localhost:${process.env.TS_PORT ?? '8080'}` },
});
