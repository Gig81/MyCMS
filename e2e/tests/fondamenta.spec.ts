import { expect, test } from '@playwright/test';

test('la home carica la SPA e vede l’API', async ({ page }) => {
  await page.goto('/');

  await expect(page.getByRole('heading', { level: 1, name: 'MyCms' })).toBeVisible();
  await expect(page.getByRole('status')).toContainText('raggiungibile');
  await expect(page.getByRole('status')).not.toContainText('non raggiungibile');
});

test('GET /api/health risponde 200 con il database raggiungibile', async ({ request }) => {
  const response = await request.get('/api/health');

  expect(response.status()).toBe(200);
  expect(await response.json()).toEqual({ status: 'ok', checks: { database: 'ok' } });
});

test('qualunque path non-API riceve la shell della SPA', async ({ page }) => {
  const response = await page.goto('/un/path/qualsiasi');

  expect(response?.status()).toBe(200);
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
});

test('i file nascosti non sono serviti', async ({ request }) => {
  for (const path of ['/.htaccess', '/.user.ini', '/.env']) {
    expect((await request.get(path)).status(), path).toBe(403);
  }
});

test('la risposta non espone la versione di PHP', async ({ request }) => {
  const response = await request.get('/api/health');

  expect(response.headers()['x-powered-by']).toBeUndefined();
});
