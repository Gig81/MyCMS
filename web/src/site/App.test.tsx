import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { App } from './App';

function mockFetch(response: Response | Error): void {
  vi.spyOn(globalThis, 'fetch').mockImplementation(() =>
    response instanceof Error ? Promise.reject(response) : Promise.resolve(response),
  );
}

describe('App', () => {
  it("mostra l'API raggiungibile quando /api/health risponde ok", async () => {
    mockFetch(Response.json({ status: 'ok', checks: { database: 'ok' } }));

    render(<App />);

    expect(await screen.findByText('raggiungibile')).toBeInTheDocument();
    expect(fetch).toHaveBeenCalledWith('/api/health', expect.anything());
  });

  it("mostra l'API non raggiungibile se la richiesta fallisce", async () => {
    mockFetch(new Error('rete assente'));

    render(<App />);

    expect(await screen.findByText('non raggiungibile')).toBeInTheDocument();
  });

  it("mostra l'API non raggiungibile se /api/health risponde 503", async () => {
    mockFetch(Response.json({ status: 'error', checks: { database: 'error' } }, { status: 503 }));

    render(<App />);

    expect(await screen.findByText('non raggiungibile')).toBeInTheDocument();
  });
});
