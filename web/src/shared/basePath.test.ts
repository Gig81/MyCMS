import { afterEach, describe, expect, it } from 'vitest';
import { basePath, withBase } from './basePath';

function setMeta(content: string | null): void {
  document.head.querySelector('meta[name="mycms-base"]')?.remove();
  if (content !== null) {
    const meta = document.createElement('meta');
    meta.name = 'mycms-base';
    meta.content = content;
    document.head.append(meta);
  }
}

describe('basePath', () => {
  afterEach(() => {
    setMeta(null);
  });

  it('vale "" senza il meta (dev server Vite)', () => {
    expect(basePath()).toBe('');
    expect(withBase('/api/health')).toBe('/api/health');
  });

  it('usa il prefisso iniettato dal backend', () => {
    setMeta('/Cartella/Cms');

    expect(basePath()).toBe('/Cartella/Cms');
    expect(withBase('/api/health')).toBe('/Cartella/Cms/api/health');
    expect(withBase('api/health')).toBe('/Cartella/Cms/api/health');
  });
});
