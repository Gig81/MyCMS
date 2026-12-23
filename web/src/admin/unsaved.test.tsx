import { fireEvent, render, screen } from '@testing-library/react';
import { useRef, useState } from 'react';
import {
  BrowserRouter,
  createMemoryRouter,
  Link,
  Route,
  RouterProvider,
  Routes,
} from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { clearDrafts, readDraft, removeDraft, writeDraft } from './draft';
import { Modal } from './ui';
import {
  hasChanges,
  installHistoryGuard,
  UnsavedProvider,
  useSaveShortcut,
  useUnsaved,
} from './unsaved';

afterEach(() => {
  localStorage.clear();
});

function Form({ onSave }: { onSave: () => void }) {
  const [text, setText] = useState('');
  const ref = useRef<HTMLFormElement>(null);
  useUnsaved(text !== '');
  useSaveShortcut(ref);
  return (
    <form
      ref={ref}
      onSubmit={(e) => {
        e.preventDefault();
        onSave();
      }}
    >
      <input
        aria-label="Titolo"
        value={text}
        onChange={(e) => {
          setText(e.target.value);
        }}
      />
      <Link to="/altra">Esci</Link>
    </form>
  );
}

function renderForm(onSave = vi.fn()) {
  const router = createMemoryRouter(
    [
      {
        path: '/',
        element: (
          <UnsavedProvider>
            <Form onSave={onSave} />
          </UnsavedProvider>
        ),
      },
      { path: '/altra', element: <p>Altra pagina</p> },
    ],
    { initialEntries: ['/'] },
  );
  render(<RouterProvider router={router} />);
}

describe('modifiche non salvate', () => {
  it('chiede conferma prima di lasciare la pagina e prima di chiudere la scheda', async () => {
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
    renderForm();
    fireEvent.change(screen.getByLabelText('Titolo'), { target: { value: 'x' } });

    const unload = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(unload);
    expect(unload.defaultPrevented).toBe(true);

    fireEvent.click(screen.getByRole('link', { name: 'Esci' }));
    await vi.waitFor(() => {
      expect(confirm).toHaveBeenCalledOnce();
    });
    expect(screen.getByLabelText('Titolo')).toHaveValue('x');

    confirm.mockReturnValue(true);
    fireEvent.click(screen.getByRole('link', { name: 'Esci' }));
    expect(await screen.findByText('Altra pagina')).toBeInTheDocument();
  });

  it('con Indietro chiede conferma e, se si annulla, resta sul form', async () => {
    installHistoryGuard();
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
    window.history.replaceState(null, '', '/');
    render(
      <BrowserRouter>
        <UnsavedProvider>
          <Routes>
            <Route path="/" element={<Link to="/form">Vai al form</Link>} />
            <Route path="/form" element={<Form onSave={vi.fn()} />} />
            <Route path="/altra" element={<p>Altra pagina</p>} />
          </Routes>
        </UnsavedProvider>
      </BrowserRouter>,
    );
    fireEvent.click(screen.getByRole('link', { name: 'Vai al form' }));
    fireEvent.change(await screen.findByLabelText('Titolo'), { target: { value: 'x' } });

    window.history.back();
    await vi.waitFor(() => {
      expect(confirm).toHaveBeenCalledOnce();
    });
    await vi.waitFor(() => {
      expect(window.location.pathname).toBe('/form');
    });
    expect(screen.getByLabelText('Titolo')).toHaveValue('x');

    confirm.mockReturnValue(true);
    window.history.back();
    expect(await screen.findByRole('link', { name: 'Vai al form' })).toBeInTheDocument();
  });

  it('salva con Ctrl+S e Cmd+S', () => {
    const onSave = vi.fn();
    renderForm(onSave);
    fireEvent.keyDown(screen.getByLabelText('Titolo'), { key: 's', ctrlKey: true });
    fireEvent.keyDown(screen.getByLabelText('Titolo'), { key: 's', metaKey: true });
    expect(onSave).toHaveBeenCalledTimes(2);
  });

  it('il modale con modifiche si chiude con Esc solo dopo conferma', () => {
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
    const onClose = vi.fn();
    render(
      <Modal title="Voce" onClose={onClose} dirty>
        <input aria-label="Nome" />
      </Modal>,
    );
    fireEvent.keyDown(screen.getByLabelText('Nome'), { key: 'Escape' });
    expect(onClose).not.toHaveBeenCalled();
    confirm.mockReturnValue(true);
    fireEvent.click(screen.getByRole('button', { name: 'Chiudi' }));
    expect(onClose).toHaveBeenCalledOnce();
  });

  it('confronta i form ignorando il paragrafo vuoto in fondo e conserva la bozza', () => {
    expect(hasChanges({ html: '<p>a</p><p></p>' }, { html: '<p>a</p>' })).toBe(false);
    expect(hasChanges({ html: '<p>b</p>' }, { html: '<p>a</p>' })).toBe(true);
    writeDraft('7', { title: 'Bozza' });
    expect(readDraft('7')?.form).toEqual({ title: 'Bozza' });
    removeDraft('7');
    expect(readDraft('7')).toBeNull();
    writeDraft('8', { title: 'Altra' });
    clearDrafts();
    expect(readDraft('8')).toBeNull();
  });
});
