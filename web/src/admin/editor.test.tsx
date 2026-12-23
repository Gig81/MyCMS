import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { RichEditor } from './components/RichEditor';

describe('editor', () => {
  it('avvisa delle immagini senza testo alternativo e apre le loro proprietà', () => {
    render(
      <RichEditor
        label="Testo"
        value={'<figure><img src="media/x.jpg" alt=""></figure><p>ciao</p>'}
        onChange={() => undefined}
      />,
    );
    expect(screen.getByRole('status')).toHaveTextContent('1 immagine è senza testo alternativo');
    fireEvent.click(screen.getByRole('button', { name: 'Aggiungi il testo alternativo' }));
    expect(screen.getByRole('dialog', { name: 'Immagine' })).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'Testo alternativo' })).toBeInTheDocument();
  });
});
