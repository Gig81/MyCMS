/// <reference types="vitest/config" />
import { rmSync } from 'node:fs';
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

// Il proxy aggiunge X-Forwarded-For/Proto/Host come il reverse proxy di produzione (§3, §11).
const proxy = { target: apiTarget, xfwd: true };

export default defineConfig(({ command }) => ({
  // In build gli asset sono relativi ("./assets/..."): il backend li rende assoluti rispetto alla
  // cartella di installazione, così lo stesso pacchetto funziona alla radice o in una sottocartella (§8).
  base: command === 'build' ? './' : '/',
  plugins: [react(), cleanAssets()],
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
