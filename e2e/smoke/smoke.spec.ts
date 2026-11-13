import { expect, test, type APIResponse } from '@playwright/test';

// Smoke test post-deploy (§12.6): solo letture, indipendente dai contenuti. Gli articoli e gli album
// da aprire si cercano con le API pubbliche; se il sito è vuoto quei controlli vengono saltati.

const SECURITY_HEADERS = ['content-security-policy', 'x-content-type-options', 'x-frame-options', 'referrer-policy'];

function expectSecurityHeaders(response: APIResponse | null, isHttps: boolean): void {
  expect(response).not.toBeNull();
  const headers = response?.headers() ?? {};
  for (const header of SECURITY_HEADERS) {
    expect(headers[header], header).toBeTruthy();
  }
  expect(headers['x-content-type-options']).toBe('nosniff');
  expect(headers['x-frame-options']).toBe('DENY');
  expect(headers['x-powered-by'], 'X-Powered-By esposto').toBeUndefined();
  if (isHttps) {
    expect(headers['strict-transport-security']).toMatch(/max-age=\d+/);
    expect(headers['strict-transport-security']).not.toContain('includeSubDomains');
  }
}

test('home: shell, contenuto e header di sicurezza', async ({ page, baseURL }) => {
  const response = await page.goto('./');
  expect(response?.status()).toBe(200);
  expectSecurityHeaders(response as unknown as APIResponse, String(baseURL).startsWith('https://'));
  await expect(page.getByRole('banner')).toBeVisible();
  await expect(page.getByRole('main')).toBeVisible();
  await expect(page).toHaveTitle(/\S/);
  const html = (await response?.text()) ?? '';
  expect(html).toContain('<link rel="canonical"');
  expect(html).toContain('id="__INITIAL__"');
});

test('API: health e risposte pubbliche', async ({ request }) => {
  const health = await request.get('api/health');
  expect(health.status()).toBe(200);
  expect(await health.json()).toEqual({ status: 'ok', checks: { database: 'ok' } });

  const site = await request.get('api/site');
  expect(site.status()).toBe(200);
  expect(site.headers()['etag']).toBeTruthy();
});

test('un articolo pubblicato si apre', async ({ page, request }) => {
  const list = (await (await request.get('api/articles?per_page=1')).json()) as { data: { title: string; url: string }[] };
  test.skip(list.data.length === 0, 'Nessun articolo pubblicato');
  const article = list.data[0];
  const response = await page.goto(article.url.replace(/^\//, ''));
  expect(response?.status()).toBe(200);
  await expect(page.getByRole('heading', { level: 1, name: article.title })).toBeVisible();
});

test('un album si apre con la lightbox', async ({ page, request }) => {
  const list = (await (await request.get('api/albums')).json()) as { data: { title: string; url: string; photo_count: number }[] };
  const album = list.data.find((a) => a.photo_count > 0);
  test.skip(album === undefined, 'Nessun album con foto');
  if (album === undefined) return;
  expect((await page.goto(album.url.replace(/^\//, '')))?.status()).toBe(200);
  await page.getByRole('button', { name: /Apri la foto 1/ }).click();
  await expect(page.getByRole('dialog')).toBeVisible();
  await page.keyboard.press('Escape');
});

test('login del sito e del pannello', async ({ page }) => {
  const response = await page.goto('accedi');
  expect(response?.status()).toBe(200);
  expect(response?.headers()['x-robots-tag']).toBe('noindex');
  await expect(page.getByRole('main').getByRole('form', { name: 'Accedi' })).toBeVisible();

  await page.goto('admin');
  await expect(page.getByRole('heading', { name: 'Amministrazione' })).toBeVisible();
});

test('pagina inesistente: 404 con la shell', async ({ page }) => {
  const response = await page.goto(`smoke-test-pagina-inesistente-${String(Date.now())}`);
  expect(response?.status()).toBe(404);
  await expect(page.getByRole('heading', { level: 1, name: 'Pagina non trovata' })).toBeVisible();
});

test('file e cartelle non pubblici non sono serviti', async ({ request }) => {
  for (const path of ['.env', '.htaccess', '.user.ini', 'app/', 'app/config/routes.php', 'app/vendor/autoload.php', 'storage/', 'storage/logs/', 'index.html', 'composer.json']) {
    const response = await request.get(path, { maxRedirects: 0 });
    expect([403, 404], `${path} → ${String(response.status())}`).toContain(response.status());
  }
});

test('sitemap e robots', async ({ request }) => {
  const sitemap = await request.get('sitemap.xml');
  expect(sitemap.status()).toBe(200);
  expect(sitemap.headers()['content-type']).toContain('xml');
  expect(await sitemap.text()).toContain('<urlset');

  const robots = await request.get('robots.txt');
  expect(robots.status()).toBe(200);
  expect(await robots.text()).toContain('Disallow:');
});

test('redirect configurato', async ({ request }) => {
  const from = process.env.SMOKE_REDIRECT_FROM;
  test.skip(from === undefined || from === '', 'SMOKE_REDIRECT_FROM non impostato');
  const response = await request.get(String(from).replace(/^\//, ''), { maxRedirects: 0 });
  expect([301, 302]).toContain(response.status());
  expect(response.headers()['location']).toBeTruthy();
});
