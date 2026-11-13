import { describe, expect, it } from 'vitest';
import type { Schemas } from '../shared/api';
import { embedUrl, joinReadMore, splitReadMore } from './components/editorNodes';
import {
  flatten,
  indent,
  moveInto,
  moveSibling,
  outdent,
  type TreeItem,
} from './components/TreeEditor';
import { runUploadQueue, type QueueItem } from './upload';

const tree = (): TreeItem[] =>
  flatten([
    { id: 1, parent_id: null },
    { id: 2, parent_id: 1 },
    { id: 3, parent_id: 1 },
    { id: 4, parent_id: null },
  ]);

const parentOf = (items: TreeItem[], id: number) => items.find((i) => i.id === id)?.parent_id;
const orderOf = (items: TreeItem[], parent: number | null) =>
  items
    .filter((i) => i.parent_id === parent)
    .sort((a, b) => a.ordering - b.ordering)
    .map((i) => i.id);

describe('albero di categorie e menu', () => {
  it('appiattisce con l’ordine dei fratelli', () => {
    expect(tree()).toEqual([
      { id: 1, parent_id: null, ordering: 0 },
      { id: 2, parent_id: 1, ordering: 0 },
      { id: 3, parent_id: 1, ordering: 1 },
      { id: 4, parent_id: null, ordering: 1 },
    ]);
  });

  it('sposta su e giù tra i fratelli', () => {
    expect(orderOf(moveSibling(tree(), 3, -1), 1)).toEqual([3, 2]);
    expect(orderOf(moveSibling(tree(), 4, -1), null)).toEqual([4, 1]);
    expect(moveSibling(tree(), 2, -1)).toEqual(tree());
  });

  it('rientra sotto il fratello precedente ed esce dopo il genitore', () => {
    const indented = indent(tree(), 4);
    expect(parentOf(indented, 4)).toBe(1);
    expect(orderOf(indented, 1)).toEqual([2, 3, 4]);

    const outdented = outdent(tree(), 2);
    expect(parentOf(outdented, 2)).toBeNull();
    expect(orderOf(outdented, null)).toEqual([1, 2, 4]);
    expect(orderOf(outdented, 1)).toEqual([3]);
  });

  it('il trascinamento dentro un discendente viene ignorato', () => {
    expect(moveInto(tree(), 1, 2)).toEqual(tree());
    const moved = moveInto(tree(), 4, 2);
    expect(parentOf(moved, 4)).toBe(2);
    expect(orderOf(moved, null)).toEqual([1]);
  });
});

describe('editor', () => {
  it('divide e ricompone il testo al separatore «Leggi tutto»', () => {
    expect(splitReadMore('<p>Intro</p><hr class="read-more"><p>Corpo</p>')).toEqual({
      intro: '<p>Intro</p>',
      body: '<p>Corpo</p>',
    });
    expect(splitReadMore('<p>Solo intro</p>')).toEqual({ intro: '<p>Solo intro</p>', body: '' });
    expect(joinReadMore('<p>Intro</p>', '<p>Corpo</p>')).toBe(
      '<p>Intro</p><hr class="read-more"><p>Corpo</p>',
    );
    expect(joinReadMore('<p>Intro</p>', '')).toBe('<p>Intro</p>');
  });

  it('converte gli indirizzi di YouTube e Vimeo in quelli di incorporamento', () => {
    expect(embedUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ')).toBe(
      'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
    );
    expect(embedUrl('https://youtu.be/dQw4w9WgXcQ')).toBe(
      'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
    );
    expect(embedUrl('https://vimeo.com/123456')).toBe('https://player.vimeo.com/video/123456');
    expect(embedUrl(' https://www.openstreetmap.org/export/embed.html ')).toBe(
      'https://www.openstreetmap.org/export/embed.html',
    );
  });
});

describe('coda di upload', () => {
  it('carica al massimo 2 file alla volta e riporta gli errori per file', async () => {
    let running = 0;
    let peak = 0;
    const upload = async (file: File): Promise<Schemas['MediaDetail']> => {
      running++;
      peak = Math.max(peak, running);
      await new Promise((resolve) => setTimeout(resolve, 5));
      running--;
      if (file.name === 'rotto.jpg') throw new Error('Formato non ammesso');
      return { id: 1 } as Schemas['MediaDetail'];
    };
    const files = ['a.jpg', 'b.jpg', 'rotto.jpg', 'c.jpg', 'd.jpg'].map(
      (name) => new File(['x'], name, { type: 'image/jpeg' }),
    );
    const updates: QueueItem[][] = [];

    const result = await runUploadQueue(files, upload, (items) => updates.push(items));

    expect(peak).toBe(2);
    expect(result.map((i) => i.status)).toEqual([
      'completato',
      'completato',
      'errore',
      'completato',
      'completato',
    ]);
    expect(result[2]?.error).toBe('Formato non ammesso');
    expect(updates[0]?.every((i) => i.status === 'in-attesa')).toBe(true);
  });
});
