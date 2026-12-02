// Passi "da browser" della prova d'installazione (tools/staging/prova-installazione.sh).
// Gira nel container Playwright, dalla cartella e2e/ (per trovare @playwright/test).
//   node primo-avvio.mjs setup      → compila /setup come farebbe una persona (§4 passo 5 della guida)
//   node primo-avvio.mjs contenuti  → /setup chiuso, login, migrazioni, primi contenuti con un upload
//   node primo-avvio.mjs aggiornamento → dopo il caricamento della nuova versione: sito «in aggiornamento»,
//                                        pannello raggiungibile, migrazioni applicate da Sistema
// Variabili: STAGING_URL, SETUP_TOKEN, ADMIN_PASSWORD.
import { chromium, expect } from '@playwright/test';

const base = `${String(process.env.STAGING_URL).replace(/\/$/, '')}/`;
const step = process.argv[2];
const admin = { username: 'staging-admin', email: 'admin@example.com', password: String(process.env.ADMIN_PASSWORD) };

const browser = await chromium.launch();
const context = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
const page = await context.newPage();
const errors = [];
page.on('pageerror', (e) => errors.push(e.message));
page.on('console', (m) => {
  // Le risposte 401/404 attese (sessione assente, /api/setup chiuso) non sono errori dell'app.
  if (m.type() === 'error' && !m.text().startsWith('Failed to load resource')) errors.push(m.text());
});

function log(message) {
  console.log(`  ✓ ${message}`);
}

try {
  if (step === 'setup') {
    await page.goto('setup');
    await expect(page.getByRole('heading', { name: 'Configurazione iniziale' })).toBeVisible();
    const form = page.getByRole('form', { name: 'Primo amministratore' });
    await form.getByLabel('Token di configurazione (SETUP_TOKEN)').fill(String(process.env.SETUP_TOKEN));
    await form.getByLabel('Username').fill(admin.username);
    await form.getByLabel('Email').fill(admin.email);
    await form.getByLabel('Nome visualizzato').fill('Amministratore di staging');
    await form.getByLabel('Password (almeno 12 caratteri)').fill(admin.password);
    await form.getByRole('button', { name: "Crea l'amministratore" }).click();
    await expect(page.getByText('Amministratore creato.')).toBeVisible({ timeout: 30_000 });
    log('setup: tabelle e primo amministratore creati dal form /setup');
  } else if (step === 'contenuti') {
    expect((await page.request.get('api/setup')).status()).toBe(404);
    await page.goto('setup');
    await expect(page.getByText('La configurazione iniziale non è disponibile')).toBeVisible();
    log('setup chiuso: /api/setup risponde 404');

    await page.goto('admin');
    const login = page.getByRole('form', { name: "Accesso all'amministrazione" });
    await login.getByLabel('Username o email').fill(admin.username);
    await login.getByLabel('Password').fill(admin.password);
    await login.getByRole('button', { name: 'Accedi' }).click();
    await expect(page.getByRole('navigation', { name: 'Amministrazione' })).toBeVisible();
    log('login nel pannello');

    const cookies = await context.cookies();
    const sid = cookies.find((c) => c.name === 'mycms_sid');
    expect(sid?.secure, 'cookie di sessione Secure dietro il proxy HTTPS').toBe(true);
    expect(sid?.httpOnly).toBe(true);
    log('cookie di sessione Secure e HttpOnly (Trusted Proxy)');

    const migrations = await (await page.request.get('api/admin/system/migrations')).json();
    expect(migrations.migrations.length).toBeGreaterThan(0);
    expect(migrations.migrations.every((m) => m.applied)).toBe(true);
    log(`migrazioni: ${migrations.migrations.length} applicate`);

    const { csrf_token: csrf } = await (await page.request.get('api/auth/csrf')).json();
    const headers = { 'X-CSRF-Token': csrf };
    async function post(path, data) {
      const response = await page.request.post(path, { headers, data });
      expect(response.status(), `${path}: ${await response.text()}`).toBe(201);
      return response.json();
    }
    const category = await post('api/admin/categories', { title: 'Notizie dallo staging' });
    await post('api/admin/articles', {
      title: 'Primo articolo dello staging',
      category_id: category.id,
      status: 'published',
      intro_html: '<p>Installazione completata seguendo la guida.</p>',
      body_html: '<p>Testo di prova.</p>',
    });
    const album = await post('api/admin/albums', { title: 'Album dello staging' });

    // Un JPEG vero, disegnato dal browser: verifica GD, scrittura di media/ e varianti.
    const jpeg = await page.evaluate(async () => {
      const canvas = document.createElement('canvas');
      canvas.width = 1600;
      canvas.height = 1000;
      const g = canvas.getContext('2d');
      const gradient = g.createLinearGradient(0, 0, 1600, 1000);
      gradient.addColorStop(0, '#0b6a66');
      gradient.addColorStop(1, '#f2c14e');
      g.fillStyle = gradient;
      g.fillRect(0, 0, 1600, 1000);
      const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
      return Array.from(new Uint8Array(await blob.arrayBuffer()));
    });
    const upload = await page.request.post('api/admin/media', {
      headers,
      multipart: {
        file: { name: 'staging.jpg', mimeType: 'image/jpeg', buffer: Buffer.from(jpeg) },
        alt: 'Sfumatura di prova',
        album_id: String(album.id),
      },
    });
    expect(upload.status(), await upload.text()).toBe(201);
    const media = await upload.json();
    const image = await page.request.get(media.url.replace(/^\//, ''));
    expect(image.status()).toBe(200);
    expect(image.headers()['content-type']).toBe('image/jpeg');
    expect((await page.request.get(media.url.replace(/^\//, '').replace(/[^/]+$/, '.htaccess'))).status()).toBe(403);
    log('upload di una foto in un album: file e varianti serviti, .htaccess di media/ negato');

    const articles = await (await page.request.get('api/articles?per_page=1')).json();
    await page.goto(articles.data[0].url.replace(/^\//, ''));
    await expect(page.getByRole('heading', { level: 1, name: 'Primo articolo dello staging' })).toBeVisible();
    log(`articolo pubblicato raggiungibile: ${articles.data[0].url}`);

    expect(errors, 'errori nella console del browser').toEqual([]);
  } else if (step === 'aggiornamento') {
    const pending = await page.request.get('./');
    if (pending.status() === 503) {
      expect(await pending.text()).toContain('Sito in aggiornamento');
      expect((await page.request.get('api/site')).status()).toBe(503);
      log('migrazioni in sospeso: il sito risponde 503 «Sito in aggiornamento», non 500');
    } else {
      // Una versione senza migrazioni nuove: il sito resta in linea anche durante l'aggiornamento.
      expect(pending.status()).toBe(200);
      log('nessuna migrazione nuova: il sito resta in linea');
    }

    await page.goto('admin');
    const login = page.getByRole('form', { name: "Accesso all'amministrazione" });
    await login.getByLabel('Username o email').fill(admin.username);
    await login.getByLabel('Password').fill(admin.password);
    await login.getByRole('button', { name: 'Accedi' }).click();
    await expect(page.getByRole('navigation', { name: 'Amministrazione' })).toBeVisible();
    log('login nel pannello della nuova versione');

    if (pending.status() === 503) {
      const notice = page.getByText('Il database va aggiornato');
      await expect(notice).toBeVisible();
      await page.getByRole('link', { name: 'Vai a Sistema → Applica le migrazioni' }).click();
      await page.getByRole('button', { name: 'Applica le migrazioni' }).click();
      await expect(page.getByText(/^Migrazioni applicate: /)).toBeVisible({ timeout: 60_000 });
      await expect(notice).toBeHidden();
      log('avviso nel pannello, migrazioni applicate da Sistema');
    }
    const migrations = await (await page.request.get('api/admin/system/migrations')).json();
    expect(migrations.migrations.every((m) => m.applied)).toBe(true);
    log(`migrazioni: ${migrations.migrations.length} applicate`);

    // Errori di console della fase "in aggiornamento" (dashboard sullo schema vecchio): attesi.
    errors.length = 0;
    await page.goto('./');
    expect((await page.request.get('./')).status()).toBe(200);
    const articles = await (await page.request.get('api/articles?per_page=1')).json();
    await page.goto(articles.data[0].url.replace(/^\//, ''));
    await expect(page.getByRole('heading', { level: 1, name: 'Primo articolo dello staging' })).toBeVisible();
    log('contenuti della versione precedente raggiungibili con la nuova');
    expect(errors, 'errori nella console del browser').toEqual([]);
  } else {
    throw new Error(`Passo sconosciuto: ${step}`);
  }
} finally {
  await browser.close();
}
