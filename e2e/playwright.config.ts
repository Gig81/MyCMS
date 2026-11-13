import { defineConfig, devices } from '@playwright/test';

// Gli E2E girano sulla build servita da Apache (stesso percorso della produzione), sia con l'app
// alla radice del dominio sia in una sottocartella (§8).
// In locale: `docker compose up`, `npm run build` in web/, poi `npm test` qui.
//
// I baseURL finiscono con "/" e nei test i path sono relativi ("api/health", non "/api/health"):
// così vengono risolti sotto la sottocartella.
const withSlash = (url: string): string => (url.endsWith('/') ? url : `${url}/`);
const rootUrl = withSlash(process.env.E2E_BASE_URL ?? 'http://localhost:8080');
const subdirUrl = withSlash(process.env.E2E_SUBDIR_URL ?? 'http://localhost:8081/sottocartella/cms');

export default defineConfig({
  testDir: './tests',
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  use: {
    trace: 'retain-on-failure',
  },
  projects: [
    { name: 'radice', use: { ...devices['Desktop Chrome'], baseURL: rootUrl } },
    { name: 'radice-mobile', use: { ...devices['Pixel 7'], baseURL: rootUrl } },
    { name: 'sottocartella', use: { ...devices['Desktop Chrome'], baseURL: subdirUrl } },
  ],
});
