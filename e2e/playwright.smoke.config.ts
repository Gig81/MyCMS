import { defineConfig, devices } from '@playwright/test';

// Smoke test post-deploy (§12.6): controlli in sola lettura su un'installazione reale.
//   SMOKE_URL=https://www.example.com/cartella/cms npm run smoke
// SMOKE_INSECURE=1 accetta certificati non validi (staging con certificato interno).
// SMOKE_REDIRECT_FROM=/vecchio-indirizzo verifica anche un redirect configurato.
const url = process.env.SMOKE_URL ?? 'http://localhost:8080';

export default defineConfig({
  testDir: './smoke',
  retries: 0,
  reporter: process.env.CI ? [['list']] : 'list',
  use: {
    baseURL: url.endsWith('/') ? url : `${url}/`,
    ignoreHTTPSErrors: process.env.SMOKE_INSECURE === '1',
    trace: 'retain-on-failure',
  },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'] } },
    { name: 'mobile', use: { ...devices['Pixel 7'] } },
  ],
});
