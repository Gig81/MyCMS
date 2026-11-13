import { expect, test } from '@playwright/test';

// Path relativi al baseURL del progetto (radice o sottocartella): vedi playwright.config.ts.

test('la home carica il sito con header, menu e contenuto', async ({ page }) => {
  const response = await page.goto('./');

  expect(response?.status()).toBe(200);
  await expect(page.getByRole('banner')).toBeVisible();
  await expect(page.getByRole('main')).toBeVisible();
  await expect(page.getByRole('heading', { level: 1 })).toBeAttached();
});

test('GET api/health risponde 200 con il database raggiungibile', async ({ request }) => {
  const response = await request.get('api/health');

  expect(response.status()).toBe(200);
  expect(await response.json()).toEqual({ status: 'ok', checks: { database: 'ok' } });
});

test('un path inesistente riceve la shell con status 404', async ({ page }) => {
  const response = await page.goto('un/path/qualsiasi');

  expect(response?.status()).toBe(404);
  await expect(page.getByRole('heading', { level: 1, name: 'Pagina non trovata' })).toBeVisible();
});

test('gli asset della shell sono serviti sotto la cartella di installazione', async ({
  page,
  baseURL,
}) => {
  const assets: string[] = [];
  page.on('response', (response) => {
    if (response.url().includes('/assets/')) {
      assets.push(`${String(response.status())} ${response.url()}`);
    }
  });

  await page.goto('un/path/annidato');
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();

  expect(assets.length).toBeGreaterThan(0);
  for (const asset of assets) {
    expect(asset).toMatch(new RegExp(`^200 ${String(baseURL)}assets/`));
  }
});

test('i file nascosti non sono serviti', async ({ request }) => {
  for (const path of ['.htaccess', '.user.ini', '.env']) {
    expect((await request.get(path)).status(), path).toBe(403);
  }
});

test('la risposta non espone la versione di PHP', async ({ request }) => {
  const response = await request.get('api/health');

  expect(response.headers()['x-powered-by']).toBeUndefined();
});
