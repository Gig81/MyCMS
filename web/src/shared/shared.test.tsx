import { render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ErrorBoundary } from './ErrorBoundary';
import { handlePreloadError } from './preloadError';
import { applyTheme, readTheme } from './theme';

afterEach(() => {
  sessionStorage.clear();
  localStorage.clear();
  document.documentElement.removeAttribute('data-theme');
});

function Broken(): never {
  throw new Error('chunk mancante');
}

describe('ErrorBoundary', () => {
  it('mostra un messaggio con il pulsante Ricarica', () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    render(
      <ErrorBoundary>
        <Broken />
      </ErrorBoundary>,
    );
    expect(screen.getByRole('alert')).toHaveTextContent('Qualcosa è andato storto');
    expect(screen.getByRole('button', { name: 'Ricarica' })).toBeInTheDocument();
  });
});

describe('chunk vecchio dopo un deploy', () => {
  it('ricarica una sola volta di seguito', () => {
    const reload = vi.fn();
    handlePreloadError(reload);
    handlePreloadError(reload);
    expect(reload).toHaveBeenCalledOnce();
  });
});

describe('tema', () => {
  it('applica e ricorda la scelta; "auto" la toglie', () => {
    applyTheme('dark');
    expect(document.documentElement).toHaveAttribute('data-theme', 'dark');
    expect(readTheme()).toBe('dark');
    applyTheme('auto');
    expect(document.documentElement).not.toHaveAttribute('data-theme');
    expect(readTheme()).toBe('auto');
  });
});
