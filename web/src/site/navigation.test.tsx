import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { Link, MemoryRouter, useNavigate } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { PREFETCH_DELAY, useLinkPrefetch } from './usePrefetch';
import { useScrollManagement } from './useScrollManagement';

afterEach(() => {
  vi.useRealTimers();
  sessionStorage.clear();
});

describe('prefetch dei link', () => {
  function Links() {
    return (
      <div {...useLinkPrefetch()}>
        <Link to="/moto?page=2">Moto</Link>
        <a href="/media/x/foto.jpg">Foto</a>
      </div>
    );
  }

  it('risolve dopo il ritardo, una volta sola, e ignora i file', async () => {
    vi.useFakeTimers();
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValue(Response.json({ type: 'category' }));
    render(
      <QueryClientProvider client={new QueryClient()}>
        <MemoryRouter>
          <Links />
        </MemoryRouter>
      </QueryClientProvider>,
    );
    const link = screen.getByRole('link', { name: 'Moto' });

    fireEvent.mouseOver(link);
    fireEvent.mouseOut(link);
    act(() => {
      vi.advanceTimersByTime(PREFETCH_DELAY);
    });
    expect(fetchMock).not.toHaveBeenCalled();

    for (let i = 0; i < 2; i++) {
      fireEvent.mouseOver(link);
      await act(async () => {
        await vi.advanceTimersByTimeAsync(PREFETCH_DELAY);
      });
    }
    fireEvent.mouseOver(screen.getByRole('link', { name: 'Foto' }));
    await act(async () => {
      await vi.advanceTimersByTimeAsync(PREFETCH_DELAY);
    });
    expect(fetchMock).toHaveBeenCalledOnce();
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/resolve?path=%2Fmoto&page=2');
  });
});

describe('scorrimento e focus', () => {
  function Screen() {
    useScrollManagement(true);
    const navigate = useNavigate();
    return (
      <>
        <button type="button" onClick={() => void navigate('?page=2')}>
          avanti
        </button>
        <button type="button" onClick={() => void navigate(-1)}>
          indietro
        </button>
        <main id="contenuto" tabIndex={-1} />
      </>
    );
  }

  it('in avanti va in cima con il focus sul contenuto, indietro ripristina la posizione', () => {
    const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined);
    render(
      <MemoryRouter initialEntries={['/moto']}>
        <Screen />
      </MemoryRouter>,
    );
    Object.defineProperty(window, 'scrollY', { value: 480, configurable: true });
    fireEvent.scroll(window);

    fireEvent.click(screen.getByRole('button', { name: 'avanti' }));
    expect(scrollTo).toHaveBeenLastCalledWith(0, 0);
    expect(screen.getByRole('main')).toHaveFocus();

    fireEvent.click(screen.getByRole('button', { name: 'indietro' }));
    expect(scrollTo).toHaveBeenLastCalledWith(0, 480);
    Object.defineProperty(window, 'scrollY', { value: 0, configurable: true });
  });
});
