import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Schemas } from '../../shared/api';
import { ArticleTable } from './ArticleList';
import { SocialLinks } from './Blocks';
import { ContactForm } from './ContactForm';
import { Lightbox } from './Lightbox';
import { Nav } from './Nav';
import { RichHtml } from './RichHtml';
import { SLIDE_INTERVAL, Slideshow } from './Slideshow';

function image(id: number, alt: string): Schemas['Image'] {
  const variant = (w: number) => ({
    width: w,
    height: Math.round(w * 0.66),
    urls: {
      jpg: `/media/x/${String(id)}-${String(w)}.jpg`,
      webp: `/media/x/${String(id)}-${String(w)}.webp`,
    },
  });
  return {
    id,
    alt,
    width: 1600,
    height: 1056,
    variants: { original: variant(1600), thumb: variant(400), medium: variant(1024) },
  };
}

function photos(count: number): Schemas['Photo'][] {
  return Array.from({ length: count }, (_, i) => ({
    id: i + 1,
    media_id: i + 1,
    caption: i === 0 ? 'Partenza' : '',
    image: image(i + 1, `Foto ${String(i + 1)}`),
  }));
}

function CurrentPath() {
  const location = useLocation();
  return <output data-testid="path">{location.pathname + location.search}</output>;
}

afterEach(() => {
  vi.useRealTimers();
});

describe('Lightbox', () => {
  it('mostra contatore e didascalia, naviga con frecce e tastiera e si chiude con Esc', () => {
    const onChange = vi.fn();
    const onClose = vi.fn();
    render(<Lightbox photos={photos(3)} index={0} onChange={onChange} onClose={onClose} />);

    const dialog = screen.getByRole('dialog', { name: 'Foto 1 di 3' });
    expect(within(dialog).getByText('1 / 3')).toBeInTheDocument();
    expect(within(dialog).getByText('Partenza')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Chiudi' })).toHaveFocus();

    fireEvent.click(screen.getByRole('button', { name: 'Foto successiva' }));
    expect(onChange).toHaveBeenLastCalledWith(1);
    fireEvent.keyDown(document, { key: 'ArrowLeft' });
    expect(onChange).toHaveBeenLastCalledWith(2);
    fireEvent.keyDown(document, { key: 'Escape' });
    expect(onClose).toHaveBeenCalledOnce();
  });

  it('cambia foto con uno swipe e usa l’alt quando manca la didascalia', () => {
    const onChange = vi.fn();
    render(<Lightbox photos={photos(3)} index={1} onChange={onChange} onClose={vi.fn()} />);

    expect(screen.getByText('Foto 2', { selector: 'span' })).toBeInTheDocument();
    const figure = screen.getByRole('dialog').querySelector('figure');
    expect(figure).not.toBeNull();
    fireEvent.pointerDown(figure as HTMLElement, { clientX: 300 });
    fireEvent.pointerUp(figure as HTMLElement, { clientX: 100 });
    expect(onChange).toHaveBeenLastCalledWith(2);
  });
});

describe('Nav', () => {
  const items: Schemas['NavItem'][] = [
    {
      id: 1,
      title: 'Moto',
      type: 'category_blog',
      url: '/moto',
      external: false,
      children: [
        {
          id: 2,
          title: 'Viaggi',
          type: 'category_blog',
          url: '/moto/viaggi',
          external: false,
          children: [],
        },
      ],
    },
    {
      id: 3,
      title: 'GitHub',
      type: 'external_url',
      url: 'https://github.com/esempio',
      external: true,
      children: [],
    },
  ];

  it('apre i sottomenu con il pulsante e li chiude con Esc', () => {
    render(
      <MemoryRouter initialEntries={['/moto/viaggi']}>
        <Nav items={items} />
      </MemoryRouter>,
    );
    const toggle = screen.getByRole('button', { name: 'Sottomenu di Moto' });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    fireEvent.click(toggle);
    expect(toggle).toHaveAttribute('aria-expanded', 'true');
    fireEvent.keyDown(screen.getByRole('link', { name: 'Viaggi' }), { key: 'Escape' });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    expect(toggle).toHaveFocus();
  });

  it('chiude il sottomenu con un clic fuori o quando il focus esce', () => {
    render(
      <MemoryRouter>
        <Nav items={items} />
        <button type="button">fuori</button>
      </MemoryRouter>,
    );
    const toggle = screen.getByRole('button', { name: 'Sottomenu di Moto' });
    const outside = screen.getByRole('button', { name: 'fuori' });
    fireEvent.click(toggle);
    // La sola pressione non chiude: nel drawer accorcerebbe la lista sotto il dito (tocco sulla voce sbagliata).
    fireEvent.pointerDown(outside);
    expect(toggle).toHaveAttribute('aria-expanded', 'true');
    fireEvent.click(outside);
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    fireEvent.click(toggle);
    fireEvent.blur(toggle, { relatedTarget: outside });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
  });

  it('apre i link esterni in una nuova scheda con rel="noopener"', () => {
    render(
      <MemoryRouter>
        <Nav items={items} />
      </MemoryRouter>,
    );
    const link = screen.getByRole('link', { name: /GitHub/ });
    expect(link).toHaveAttribute('target', '_blank');
    expect(link).toHaveAttribute('rel', 'noopener');
    expect(screen.getByRole('button', { name: 'Menu' })).toHaveAttribute('aria-expanded', 'false');
  });
});

describe('Slideshow', () => {
  const slides = [1, 2, 3].map((id) => ({
    media_id: id,
    title: `Slide ${String(id)}`,
    link: '',
    image: image(id, `Immagine ${String(id)}`),
  }));

  it('avanza da sola e si ferma con il pulsante Pausa', () => {
    vi.useFakeTimers();
    render(
      <MemoryRouter>
        <Slideshow slides={slides} />
      </MemoryRouter>,
    );
    const current = () =>
      screen
        .getAllByRole('group', { hidden: true })
        .findIndex((g) => g.getAttribute('aria-hidden') === 'false');
    expect(current()).toBe(0);
    act(() => {
      vi.advanceTimersByTime(SLIDE_INTERVAL);
    });
    expect(current()).toBe(1);
    fireEvent.click(screen.getByRole('button', { name: /Pausa/ }));
    act(() => {
      vi.advanceTimersByTime(SLIDE_INTERVAL * 3);
    });
    expect(current()).toBe(1);
    fireEvent.click(screen.getByRole('button', { name: 'Slide 3' }));
    expect(current()).toBe(2);
  });

  it('scarica solo la slide corrente e la successiva, la prima con priorità alta', () => {
    const { container } = render(
      <MemoryRouter>
        <Slideshow slides={slides} />
      </MemoryRouter>,
    );
    const images = container.querySelectorAll('img');
    expect(images).toHaveLength(2);
    expect(images[0]).toHaveAttribute('fetchpriority', 'high');
    expect(images[1]).not.toHaveAttribute('fetchpriority');
    expect(container.querySelector('svg[viewBox]')).toHaveAttribute('viewBox', '0 0 1600 1056');
  });

  it('con prefers-reduced-motion non parte da sola', () => {
    vi.useFakeTimers();
    vi.stubGlobal('matchMedia', (query: string) => ({
      matches: query.includes('reduce'),
      media: query,
    }));
    render(
      <MemoryRouter>
        <Slideshow slides={slides} />
      </MemoryRouter>,
    );
    act(() => {
      vi.advanceTimersByTime(SLIDE_INTERVAL * 2);
    });
    expect(screen.getAllByRole('group', { hidden: true })[0]).toHaveAttribute(
      'aria-hidden',
      'false',
    );
    expect(screen.getByRole('button', { name: /Avvia/ })).toBeInTheDocument();
    vi.unstubAllGlobals();
  });
});

describe('RichHtml', () => {
  it('apre i link interni con il router e lascia stare quelli esterni', () => {
    render(
      <MemoryRouter initialEntries={['/']}>
        <Routes>
          <Route
            path="*"
            element={
              <>
                <RichHtml
                  html={
                    '<p><a href="moto/viaggi?page=2">interno</a> <a href="https://example.org/">esterno</a></p>'
                  }
                />
                <CurrentPath />
              </>
            }
          />
        </Routes>
      </MemoryRouter>,
    );
    fireEvent.click(screen.getByText('interno'));
    expect(screen.getByTestId('path')).toHaveTextContent('/moto/viaggi?page=2');

    const external = screen.getByText('esterno');
    const event = new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 });
    external.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(false);
  });
});

describe('ContactForm', () => {
  it('valida i campi e il consenso privacy prima di inviare', () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(Response.json({ form_token: '1.abc' }));
    render(
      <MemoryRouter>
        <ContactForm privacyHtml="<p>Informativa</p>" />
      </MemoryRouter>,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Invia' }));

    expect(screen.getByLabelText('Nome')).toHaveAttribute('aria-invalid', 'true');
    expect(screen.getByText('Indica un indirizzo email valido.')).toBeInTheDocument();
    expect(screen.getByText(/devi accettare l'informativa/)).toBeInTheDocument();
    expect(fetch).toHaveBeenCalledTimes(1); // solo il token del form
  });

  it('invia il messaggio con il token e mostra la conferma', async () => {
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = input instanceof Request ? input.url : input.toString();
      if (url.endsWith('/api/contact/form-token'))
        return Promise.resolve(Response.json({ form_token: '1.abc' }));
      if (url.endsWith('/api/auth/csrf'))
        return Promise.resolve(Response.json({ csrf_token: 'a'.repeat(64) }));
      return Promise.resolve(
        Response.json({ message: 'Grazie, il messaggio è stato inviato.' }, { status: 202 }),
      );
    });
    render(
      <MemoryRouter>
        <ContactForm privacyHtml="" />
      </MemoryRouter>,
    );
    await act(async () => {
      await Promise.resolve();
    });

    fireEvent.change(screen.getByLabelText('Nome'), { target: { value: 'Mario' } });
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'mario@example.com' } });
    fireEvent.change(screen.getByLabelText('Oggetto'), { target: { value: 'Ciao' } });
    fireEvent.change(screen.getByLabelText('Messaggio'), { target: { value: 'Un messaggio' } });
    fireEvent.click(screen.getByRole('checkbox'));
    fireEvent.click(screen.getByRole('button', { name: 'Invia' }));

    expect(await screen.findByText('Grazie, il messaggio è stato inviato.')).toBeInTheDocument();
    const post = fetchMock.mock.calls.find(
      ([url]) => typeof url === 'string' && url.endsWith('/api/contact'),
    );
    expect(post).toBeDefined();
    const body = JSON.parse(post?.[1]?.body as string) as Record<string, unknown>;
    expect(body).toMatchObject({ name: 'Mario', privacy: true, form_token: '1.abc', website: '' });
  });
});

describe('elenchi e profili', () => {
  it('segnala gli articoli in evidenza nella tabella', () => {
    const article = (id: number, featured: boolean): Schemas['ArticleSummary'] => ({
      id,
      title: `Articolo ${String(id)}`,
      slug: `a-${String(id)}`,
      url: `/a-${String(id)}`,
      intro_html: '',
      has_more: false,
      published_at: null,
      is_featured: featured,
      access: 'public',
      hits: 0,
      author: null,
      category: null,
      tags: [],
    });
    render(
      <MemoryRouter>
        <ArticleTable articles={[article(1, true), article(2, false)]} />
      </MemoryRouter>,
    );
    expect(screen.getAllByText('In evidenza')).toHaveLength(1);
  });

  it('mostra un’icona nascosta agli screen reader accanto a ogni profilo', () => {
    const { container } = render(
      <MemoryRouter>
        <SocialLinks links={[{ network: 'github', url: 'https://github.com/x', label: '' }]} />
      </MemoryRouter>,
    );
    expect(screen.getByRole('link', { name: /^GitHub/ })).toBeInTheDocument();
    expect(container.querySelector('svg[data-network="github"]')).toHaveAttribute(
      'aria-hidden',
      'true',
    );
  });
});
