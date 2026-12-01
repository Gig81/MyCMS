import { render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { describe, expect, it, vi } from 'vitest';
import { VisitCounter } from './Blocks';
import { MediaPlayer } from './media/MediaPlayer';
import { RichHtml } from './RichHtml';

vi.mock('./media/VideoJsPlayer', () => ({
  default: (props: { kind: string; src: string; label: string; loop?: boolean }) => (
    <div
      data-testid="videojs"
      data-kind={props.kind}
      data-src={props.src}
      data-loop={String(props.loop)}
    >
      {props.label}
    </div>
  ),
}));

describe('VisitCounter', () => {
  const visits = {
    counted: true,
    page: 1234,
    site: 56789,
    countries: [
      { country: 'IT', hits: 40 },
      { country: 'FR', hits: 3 },
    ],
  };

  it('mostra visite della pagina, totale e paesi con attribuzione', () => {
    render(
      <VisitCounter
        config={{ show_page: true, show_total: true, show_countries: true }}
        visits={visits}
      />,
    );
    expect(screen.getByText('Questa pagina').nextSibling).toHaveTextContent('1234');
    expect(screen.getByText('Visitatori del sito').nextSibling).toHaveTextContent(/56.?789/);
    const list = screen.getByRole('list');
    expect(within(list).getByText('Italia')).toBeInTheDocument();
    expect(within(list).getByText('Francia')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /DB-IP/ })).toHaveAttribute(
      'href',
      'https://db-ip.com',
    );
  });

  it('rispetta la configurazione del blocco', () => {
    render(
      <VisitCounter
        config={{ show_page: false, show_total: true, show_countries: false }}
        visits={visits}
      />,
    );
    expect(screen.queryByText('Questa pagina')).not.toBeInTheDocument();
    expect(screen.queryByRole('list')).not.toBeInTheDocument();
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
  });
});

describe('Player audio/video (P19)', () => {
  it('carica il player Video.js per un file della media library sotto il prefisso', async () => {
    render(<MediaPlayer kind="audio" src="/media/2026/12/x/original.mp3" label="Sigla" />);
    const player = await screen.findByTestId('videojs');
    expect(player).toHaveAttribute('data-kind', 'audio');
    expect(player.getAttribute('data-src')).toMatch(/\/media\/2026\/12\/x\/original\.mp3$/);
    expect(player).toHaveTextContent('Sigla');
  });

  it('sostituisce gli audio e i video dei contenuti HTML con il player', async () => {
    const { container } = render(
      <MemoryRouter>
        <RichHtml
          html={
            '<p>Ascolta:</p><audio src="media/a.mp3" loop></audio><video src="https://cdn.example.org/b.mp4"></video>'
          }
        />
      </MemoryRouter>,
    );
    await waitFor(() => {
      expect(screen.getAllByTestId('videojs')).toHaveLength(2);
    });
    const [audio, video] = screen.getAllByTestId('videojs');
    expect(audio).toHaveAttribute('data-loop', 'true');
    expect(audio?.getAttribute('data-src')).toMatch(/\/media\/a\.mp3$/);
    expect(video).toHaveAttribute('data-src', 'https://cdn.example.org/b.mp4');
    expect(container.querySelector('audio, video')).toBeNull();
  });
});
