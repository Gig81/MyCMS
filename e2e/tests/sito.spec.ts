import { expect, test, type Page } from '@playwright/test';

// Sito pubblico (§6.1, §11) sui dati di `bin/mycms seed:demo`. Path relativi al baseURL del progetto
// (radice o sottocartella). L'utente registrato di prova è creato dal seed.

const SOCIO = { username: 'socio', password: 'Password-socio-di-prova' };

/** Su mobile le voci del menu sono nel drawer: si apre prima di cliccare. */
async function openMenuIfNeeded(page: Page): Promise<void> {
  const toggle = page.getByRole('button', { name: 'Menu', exact: true });
  if (await toggle.isVisible()) {
    await toggle.click();
  }
}

function nav(page: Page) {
  return page.getByRole('navigation', { name: 'Menu principale' });
}

test('navigazione dal menu fino a un articolo', async ({ page }) => {
  await page.goto('./');
  await openMenuIfNeeded(page);
  await nav(page).getByRole('link', { name: 'Moto', exact: true }).click();

  await expect(page.getByRole('heading', { level: 1, name: 'Moto' })).toBeVisible();
  await expect(page).toHaveURL(/\/moto$/);
  await expect(page).toHaveTitle('Moto · MyCms demo');

  await page.getByRole('link', { name: 'Passo dello Stelvio' }).first().click();
  await expect(page.getByRole('heading', { level: 1, name: 'Passo dello Stelvio' })).toBeVisible();
  await expect(page).toHaveURL(/\/moto\/viaggi\/passo-dello-stelvio$/);
  await expect(page.getByRole('main').getByRole('link', { name: 'Viaggi' })).toBeVisible();
});

test('un articolo caricato direttamente ha meta e contenuto senza JavaScript', async ({ page, baseURL }) => {
  const response = await page.goto('moto/viaggi/passo-dello-stelvio');
  expect(response?.status()).toBe(200);
  const html = (await response?.text()) ?? '';

  expect(html).toContain('<title>Passo dello Stelvio · MyCms demo</title>');
  expect(html).toMatch(/<link rel="canonical" href="[^"]*\/moto\/viaggi\/passo-dello-stelvio">/);
  expect(html).toContain('<noscript>');
  await expect(page.getByRole('heading', { level: 1, name: 'Passo dello Stelvio' })).toBeVisible();
  expect(baseURL).toBeDefined();
});

test('album con lightbox navigabile da tastiera', async ({ page }) => {
  await page.goto('album/dolomiti-in-moto');
  await expect(page.getByRole('heading', { level: 1, name: 'Dolomiti in moto' })).toBeVisible();

  await page.getByRole('button', { name: /Apri la foto 1/ }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('1 / 8');
  await expect(dialog).toContainText("Partenza all'alba");

  await page.keyboard.press('ArrowRight');
  await expect(dialog).toContainText('2 / 8');
  await page.keyboard.press('ArrowLeft');
  await page.keyboard.press('ArrowLeft');
  await expect(dialog).toContainText('8 / 8');

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
});

test('ricerca dal campo nell’header', async ({ page }) => {
  await page.goto('./');
  await page.getByRole('searchbox', { name: 'Cerca nel sito' }).fill('stelvio');
  await page.getByRole('button', { name: 'Cerca', exact: true }).click();

  await expect(page).toHaveURL(/\/cerca\?q=stelvio$/);
  await expect(page.getByRole('status')).toContainText('per «stelvio»');
  await expect(page.getByRole('main').getByRole('link', { name: 'Passo dello Stelvio' })).toBeVisible();
});

test('area riservata: 401 per gli ospiti, contenuto dopo il login', async ({ page }) => {
  const response = await page.goto('area-soci');
  expect(response?.status()).toBe(401);
  await expect(page.getByRole('heading', { level: 1, name: 'Accesso riservato' })).toBeVisible();

  const form = page.getByRole('main').getByRole('form', { name: 'Accedi' });
  await form.getByLabel('Username o email').fill(SOCIO.username);
  await form.getByLabel('Password').fill(SOCIO.password);
  await form.getByRole('button', { name: 'Accedi' }).click();

  await expect(page.getByRole('heading', { level: 1, name: 'Area soci' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Tracce GPS dei percorsi' }).first()).toBeVisible();
  await openMenuIfNeeded(page);
  await expect(nav(page).getByRole('link', { name: 'Area soci' })).toBeVisible();
});

test('redirect 301 da un vecchio indirizzo', async ({ page }) => {
  const response = await page.goto('vecchio-blog');

  expect(response?.request().redirectedFrom()?.url()).toMatch(/\/vecchio-blog$/);
  const redirect = await response?.request().redirectedFrom()?.response();
  expect(redirect?.status()).toBe(301);
  await expect(page).toHaveURL(/\/moto$/);
  await expect(page.getByRole('heading', { level: 1, name: 'Moto' })).toBeVisible();
});

test('un indirizzo inesistente risponde 404 e viene registrato', async ({ page, request }) => {
  const path = `pagina-inesistente-${String(Date.now())}`;
  const response = await page.goto(path);
  expect(response?.status()).toBe(404);
  await expect(page.getByRole('heading', { level: 1, name: 'Pagina non trovata' })).toBeVisible();

  // Il registro dei 404 si legge dall'API admin (utente di sviluppo o creato dalla CI).
  const csrf = (await (await request.get('api/auth/csrf')).json()) as { csrf_token: string };
  const login = await request.post('api/auth/login', {
    headers: { 'X-CSRF-Token': csrf.csrf_token },
    data: { username: process.env.E2E_ADMIN_USER ?? 'admin', password: process.env.E2E_ADMIN_PASSWORD ?? 'Password-sviluppo-locale' },
  });
  expect(login.status()).toBe(200);
  const log = (await (await request.get(`api/admin/not-found?q=${path}`)).json()) as { data: { path: string; hits: number }[] };
  expect(log.data).toEqual([expect.objectContaining({ path: `/${path}`, hits: 1 })]);
});

test('pagina contatti con profili e form', async ({ page }) => {
  await page.goto('chi-sono/contatti');
  await expect(page.getByRole('heading', { level: 1, name: 'Contatti' })).toBeVisible();
  await expect(page.getByRole('main').getByRole('link', { name: /GitHub/ })).toHaveAttribute('rel', 'me noopener');

  const form = page.getByRole('form', { name: 'Scrivimi' });
  await form.getByRole('button', { name: 'Invia' }).click();
  await expect(form.getByText("Per inviare il messaggio devi accettare l'informativa sulla privacy.")).toBeVisible();

  await form.getByLabel('Nome').fill('Prova E2E');
  await form.getByLabel('Email').fill('prova@example.com');
  await form.getByLabel('Oggetto').fill('Messaggio di prova');
  await form.getByLabel('Messaggio').fill('Scritto da Playwright.');
  await form.getByRole('checkbox').check();
  await page.waitForTimeout(3200); // tempo minimo di compilazione (P16)
  await form.getByRole('button', { name: 'Invia' }).click();
  await expect(page.getByText('Grazie, il messaggio è stato inviato.')).toBeVisible();
});

test('sitemap e pagine noindex', async ({ request }) => {
  const sitemap = await request.get('sitemap.xml');
  expect(sitemap.status()).toBe(200);
  const xml = await sitemap.text();
  expect(xml).toContain('/moto/viaggi/passo-dello-stelvio</loc>');
  expect(xml).not.toContain('area-soci');

  const search = await request.get('cerca?q=moto');
  expect(search.headers()['x-robots-tag']).toBe('noindex');
});

test('player audio con stop e ripeti, colonna destra e contatore visite', async ({ page }) => {
  await page.goto('radio/come-ho-iniziato-con-la-radio');
  const sidebar = page.getByRole('complementary', { name: 'Barra laterale' });
  // Colonna destra dell'articolo (P21): widget sopra i blocchi globali.
  const widget = sidebar.getByRole('region', { name: 'Ascolta una chiamata' });
  await expect(widget).toBeVisible();
  await expect(sidebar.getByRole('region', { name: 'Dal contest' })).toBeVisible();

  // Player Video.js (P19) con i comandi in italiano, Stop e Ripeti.
  const controls = widget.getByRole('group', { name: 'Comandi di riproduzione' });
  await expect(controls).toBeVisible();
  const loop = controls.getByRole('button', { name: 'Ripeti' });
  await expect(loop).toHaveAttribute('aria-pressed', 'false');
  await loop.click();
  await expect(loop).toHaveAttribute('aria-pressed', 'true');
  await controls.getByRole('button', { name: 'Riproduci' }).click();
  await expect(controls.getByRole('button', { name: 'Pausa' })).toBeVisible();
  await controls.getByRole('button', { name: 'Stop' }).click();
  await expect(controls.getByRole('button', { name: 'Riproduci' })).toBeVisible();
  await expect(widget.getByRole('slider', { name: 'Scorrimento' })).toHaveAttribute('aria-valuenow', '0');

  // Anche l'audio nel testo dell'articolo diventa il player.
  await expect(page.getByRole('main').getByRole('group', { name: 'Comandi di riproduzione' })).toBeVisible();

  // Contatore visite (P22): pannello discreto con le visite della pagina e del sito.
  const visits = sidebar.getByRole('region', { name: 'Visite' });
  await expect(visits.getByText('Questa pagina')).toBeVisible();
  await expect(visits.getByText('Visitatori del sito')).toBeVisible();
});
