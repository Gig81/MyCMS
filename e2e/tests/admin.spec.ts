import { expect, test, type Page } from '@playwright/test';

// Pannello di amministrazione (§6.2): ciclo completo di album, articolo e menu senza accesso diretto
// al DB, verificato sul sito. Ogni esecuzione usa nomi unici e ripulisce ciò che crea.

const ADMIN = {
  username: process.env.E2E_ADMIN_USER ?? 'admin',
  password: process.env.E2E_ADMIN_PASSWORD ?? 'Password-sviluppo-locale',
};

// PNG 1×1 valido: la ricodifica e le varianti le fa il server.
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64');

async function login(page: Page): Promise<void> {
  await page.goto('admin');
  await page.getByLabel('Username o email').fill(ADMIN.username);
  await page.getByLabel('Password').fill(ADMIN.password);
  await page.getByRole('button', { name: 'Accedi' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Dashboard' })).toBeVisible();
}

test.describe('amministrazione', () => {
  test.skip(({ isMobile }) => isMobile, 'Il pannello si prova su desktop');

  test('ciclo completo di album, articolo e menu', async ({ page }, info) => {
    test.setTimeout(120_000);
    page.on('dialog', (dialog) => void dialog.accept());
    const stamp = `${info.project.name}-${String(Date.now())}`;
    const albumTitle = `Album E2E ${stamp}`;
    const articleTitle = `Articolo E2E ${stamp}`;
    const menuTitle = `Menu E2E ${stamp}`;
    // Id di ciò che il test crea, letti dalle risposte delle API: la pulizia avviene anche se fallisce.
    const created: Record<'media' | 'albums' | 'articles' | 'menu-items', number[]> = { media: [], albums: [], articles: [], 'menu-items': [] };
    page.on('response', (response) => {
      const match = /\/api\/admin\/(media|albums|articles|menu-items)$/.exec(new URL(response.url()).pathname);
      if (response.request().method() === 'POST' && match !== null && response.status() === 201) {
        const kind = match[1] as keyof typeof created;
        void response.json().then((body: { id: number }) => created[kind].push(body.id));
      }
    });

    try {
      await login(page);

      // Album con due foto caricate, didascalia salvata.
      await page.goto('admin/album/nuovo');
      await page.getByRole('textbox', { name: 'Titolo', exact: true }).fill(albumTitle);
      await page.getByRole('button', { name: 'Salva', exact: true }).click();
      await expect(page).toHaveURL(/\/admin\/album\/\d+$/);
      await page.getByTestId('upload-input').first().setInputFiles([
        // Nomi con il timbro del test: i progetti radice e sottocartella girano in parallelo.
        { name: `prima-${stamp}.png`, mimeType: 'image/png', buffer: PNG },
        { name: `seconda-${stamp}.png`, mimeType: 'image/png', buffer: PNG },
      ]);
      // A upload finito l'album viene ricaricato con le nuove foto.
      await expect(page.getByRole('heading', { name: 'Foto (2)' })).toBeVisible({ timeout: 20_000 });
      await page.getByLabel('Didascalia della foto 1').fill('Prima foto E2E');
      await page.getByRole('button', { name: 'Salva ordine, didascalie e copertina' }).click();
      await expect(page.getByText('Foto salvate.')).toBeVisible();

      // Articolo con un'immagine dalla media library, pubblicato.
      await page.goto('admin/articoli/nuovo');
      await page.getByRole('textbox', { name: 'Titolo', exact: true }).fill(articleTitle);
      const editor = page.getByRole('textbox', { name: 'Testo' });
      await editor.click();
      await editor.pressSequentially('Testo scritto dal test end-to-end.');
      await page.getByRole('button', { name: 'Immagine dalla media library' }).click();
      const picker = page.getByRole('dialog', { name: "Scegli un'immagine" });
      await picker.getByRole('button', { name: new RegExp(`seconda-${stamp}\\.png`) }).first().click();
      await expect(editor.locator('figure img')).toHaveCount(1);
      await page.getByRole('combobox', { name: 'Stato', exact: true }).selectOption('published');
      await page.getByRole('button', { name: 'Salva', exact: true }).click();
      await expect(page).toHaveURL(/\/admin\/articoli\/\d+$/);

      const [sitePage] = await Promise.all([page.context().waitForEvent('page'), page.getByRole('link', { name: 'Vedi sul sito' }).click()]);
      await expect(sitePage.getByRole('heading', { level: 1, name: articleTitle })).toBeVisible();
      await expect(sitePage.getByRole('main').locator('figure img')).toBeVisible();
      await sitePage.close();

      // Voce di menu verso l'album, spostata di una posizione e salvata.
      await page.goto('admin/menu');
      await page.getByRole('button', { name: 'Nuova voce' }).click();
      const form = page.getByRole('dialog', { name: 'Nuova voce di menu' });
      await form.getByRole('textbox', { name: 'Titolo', exact: true }).fill(menuTitle);
      await form.getByRole('combobox', { name: 'Tipo', exact: true }).selectOption('album');
      await form.getByRole('combobox', { name: 'Album', exact: true }).selectOption({ label: albumTitle });
      await form.getByRole('button', { name: 'Salva' }).click();
      await expect(page.getByText(`Voce «${menuTitle}» salvata.`)).toBeVisible();
      const row = page.locator('li', { has: page.getByText(menuTitle, { exact: true }) }).first();
      await row.getByRole('button', { name: 'Sposta su' }).first().click();
      await page.getByRole('button', { name: "Salva l'ordine" }).click();
      await expect(page.getByText('Menu salvato.')).toBeVisible();

      await page.goto('./');
      const toggle = page.getByRole('button', { name: 'Menu', exact: true });
      if (await toggle.isVisible()) await toggle.click();
      await page.getByRole('navigation', { name: 'Menu principale' }).getByRole('link', { name: menuTitle }).click();
      await expect(page.getByRole('heading', { level: 1, name: albumTitle })).toBeVisible();
      await page.getByRole('button', { name: /Apri la foto 1/ }).click();
      await expect(page.getByRole('dialog')).toContainText('Prima foto E2E');
      await page.keyboard.press('Escape');

      // Pulizia, sempre dal pannello o dalle API admin.
      await page.goto('admin/menu');
      await page.locator('li', { has: page.getByText(menuTitle, { exact: true }) }).first().getByRole('button', { name: 'Elimina' }).first().click();
      await expect(page.getByText(`Voce «${menuTitle}» eliminata.`)).toBeVisible();
      await page.goto('admin/album');
      await page.getByRole('row', { name: new RegExp(albumTitle) }).getByRole('button', { name: 'Elimina' }).click();
      await expect(page.getByText(`Album «${albumTitle}» eliminato.`)).toBeVisible();
    } finally {
      const csrf = ((await (await page.request.get('api/auth/csrf')).json()) as { csrf_token: string }).csrf_token;
      const headers = { 'X-CSRF-Token': csrf };
      const remove = async (path: string) => {
        const status = (await page.request.delete(path, { headers })).status();
        expect([200, 204, 404], `${path} → ${String(status)}`).toContain(status);
      };
      for (const id of created['menu-items'].reverse()) await remove(`api/admin/menu-items/${String(id)}`);
      for (const id of created.albums) await remove(`api/admin/albums/${String(id)}`);
      for (const id of created.articles) {
        await remove(`api/admin/articles/${String(id)}`);
        await remove(`api/admin/articles/${String(id)}?permanent=1`);
      }
      for (const id of created.media) await remove(`api/admin/media/${String(id)}`);
    }
  });

  test('un utente registrato non entra nel pannello', async ({ page }) => {
    await page.goto('admin');
    await page.getByLabel('Username o email').fill('socio');
    await page.getByLabel('Password').fill('Password-socio-di-prova');
    await page.getByRole('button', { name: 'Accedi' }).click();
    await expect(page.getByRole('heading', { name: 'Accesso negato' })).toBeVisible();
  });
});
