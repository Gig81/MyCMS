/// <reference types="vitest/config" />
import { createHash } from 'node:crypto';
import { readFileSync, rmSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import { defineConfig, type Plugin } from 'vite';

// La build finisce in api/public (index.html + assets/), con lo stesso layout del pacchetto di deploy (§12).
const outDir = fileURLToPath(new URL('../api/public', import.meta.url));
const apiTarget = process.env.VITE_API_TARGET ?? 'http://localhost:8080';

/** Svuota api/public/assets prima della build: emptyOutDir non si può usare perché api/public contiene index.php. */
function cleanAssets(): Plugin {
  return {
    name: 'mycms-clean-assets',
    apply: 'build',
    buildStart() {
      rmSync(`${outDir}/assets`, { recursive: true, force: true });
    },
  };
}

/**
 * Script del tema (theme/theme-init.js): classico e bloccante in <head>, perché il tema scelto valga
 * dal primo paint. In build diventa un asset con hash, così segue gli altri nel deploy e il backend ne
 * rende assoluto il percorso "./assets/..." (§8).
 */
function themeScript(): Plugin {
  const file = fileURLToPath(new URL('./theme/theme-init.js', import.meta.url));
  let asset: string | null = null;
  return {
    name: 'mycms-theme-script',
    buildStart() {
      if (this.environment.config.command !== 'build') return;
      const source = readFileSync(file, 'utf8');
      const hash = createHash('sha256').update(source).digest('hex').slice(0, 8);
      asset = `assets/theme-init-${hash}.js`;
      this.emitFile({ type: 'asset', fileName: asset, source });
    },
    transformIndexHtml() {
      const src = asset === null ? '/theme/theme-init.js' : `./${asset}`;
      return [{ tag: 'script', attrs: { src }, injectTo: 'head' }];
    },
  };
}

// Il proxy aggiunge X-Forwarded-For/Proto/Host come il reverse proxy di produzione (§3, §11).
const proxy = { target: apiTarget, xfwd: true };

export default defineConfig(({ command }) => ({
  // In build gli asset sono relativi ("./assets/..."): il backend li rende assoluti rispetto alla
  // cartella di installazione, così lo stesso pacchetto funziona alla radice o in una sottocartella (§8).
  base: command === 'build' ? './' : '/',
  plugins: [react(), cleanAssets(), themeScript()],
  build: {
    outDir,
    emptyOutDir: false,
    assetsDir: 'assets',
    // Il chunk dell'admin (con TipTap) supera i 500 kB non compressi, ma si carica solo sotto /admin.
    chunkSizeWarningLimit: 700,
  },
  server: {
    port: 5173,
    strictPort: true,
    proxy: {
      '/api': proxy,
      '/sitemap.xml': proxy,
      '/robots.txt': proxy,
      // I media stanno in api/public/media e li serve Apache: senza proxy Vite risponderebbe con index.html.
      '/media': proxy,
    },
    // Su Windows/macOS i bind mount di Docker non propagano gli eventi del filesystem.
    watch: { usePolling: process.env.VITE_USE_POLLING === '1' },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['./tests/setup.ts'],
    include: ['src/**/*.test.{ts,tsx}', 'tests/**/*.test.{ts,tsx}'],
    css: { modules: { classNameStrategy: 'non-scoped' } },
  },
}));
