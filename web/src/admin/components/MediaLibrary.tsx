import { useQueryClient } from '@tanstack/react-query';
import { useRef, useState } from 'react';
import type { Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';
import { cx } from '../../shared/cx';
import styles from '../admin.module.css';
import { Button, Modal, Pager, useApi, useDebounced } from '../ui';
import { runUploadQueue, uploadMedia, type QueueItem } from '../upload';

type Media = Schemas['Media'];

export function thumbUrl(media: Schemas['Image']): string {
  const variant = media.variants.thumb;
  return withBase(Object.values(variant.urls)[0] ?? '');
}

/** Upload multiplo con coda (M2) e stato per file. */
export function UploadButton({
  albumId,
  onDone,
  label = 'Carica immagini',
}: {
  albumId?: number;
  onDone?: (items: QueueItem[]) => void;
  label?: string;
}) {
  const input = useRef<HTMLInputElement>(null);
  const client = useQueryClient();
  const [queue, setQueue] = useState<QueueItem[]>([]);
  const start = async (files: File[]) => {
    const result = await runUploadQueue(
      files,
      (file) => uploadMedia(file, albumId === undefined ? {} : { albumId }),
      setQueue,
    );
    await client.invalidateQueries({ queryKey: ['media'] });
    await client.invalidateQueries({ queryKey: ['albums'] });
    onDone?.(result);
  };
  const busy = queue.some((item) => item.status === 'in-attesa' || item.status === 'in-corso');
  const done = queue.filter((item) => item.status === 'completato').length;
  return (
    <div>
      <input
        ref={input}
        type="file"
        accept="image/jpeg,image/png,image/gif,image/webp"
        multiple
        hidden
        aria-label={label}
        data-testid="upload-input"
        onChange={(e) => {
          const files = Array.from(e.target.files ?? []);
          e.target.value = '';
          if (files.length > 0) void start(files);
        }}
      />
      <Button
        variant="primary"
        disabled={busy}
        onClick={() => {
          input.current?.click();
        }}
      >
        {label}
      </Button>
      {queue.length > 0 && (
        <div role="status" aria-live="polite">
          <p className={styles.muted}>
            {busy
              ? `Caricamento: ${String(done)} di ${String(queue.length)}…`
              : `Caricate ${String(done)} di ${String(queue.length)}.`}
          </p>
          <ul className={styles.queue}>
            {queue
              .filter((item) => item.status !== 'completato' || !busy)
              .map((item) => (
                <li key={item.id} className={item.status === 'errore' ? styles.warning : undefined}>
                  {item.name}: {item.status}
                  {item.error !== undefined && ` — ${item.error}`}
                </li>
              ))}
          </ul>
        </div>
      )}
    </div>
  );
}

/** Griglia della media library con ricerca e paginazione; `onSelect` riceve l'immagine scelta. */
export function MediaGrid({
  onSelect,
  selectedId,
}: {
  onSelect: (media: Media) => void;
  selectedId?: number;
}) {
  const [q, setQ] = useState('');
  const [unused, setUnused] = useState(false);
  const [page, setPage] = useState(1);
  const query = useDebounced(q);
  const list = useApi<{ data: Media[]; meta: Schemas['PageMeta'] }>(
    ['media', query, unused, page],
    `/api/admin/media?page=${String(page)}&q=${encodeURIComponent(query)}${unused ? '&unused=1' : ''}`,
  );
  return (
    <div>
      <div className={styles.toolbar}>
        <input
          className={styles.input}
          style={{ maxWidth: '20rem' }}
          type="search"
          placeholder="Cerca per nome o testo alternativo"
          aria-label="Cerca immagini"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
        />
        <label className={styles.check}>
          <input
            type="checkbox"
            checked={unused}
            onChange={(e) => {
              setUnused(e.target.checked);
              setPage(1);
            }}
          />
          Solo non usate
        </label>
      </div>
      {list.data !== undefined && (
        <>
          <ul className={styles.mediaGrid}>
            {list.data.data.map((media) => (
              <li key={media.id}>
                <button
                  type="button"
                  className={cx(styles.mediaItem, media.id === selectedId && styles.selected)}
                  aria-pressed={media.id === selectedId}
                  onClick={() => {
                    onSelect(media);
                  }}
                >
                  <img src={thumbUrl(media)} alt="" loading="lazy" />
                  <span>{media.original_name}</span>
                  {media.alt === '' ? (
                    <span className={styles.warning}>Manca il testo alternativo</span>
                  ) : (
                    <span className={styles.muted}>{media.alt}</span>
                  )}
                </button>
              </li>
            ))}
          </ul>
          <Pager
            page={page}
            perPage={list.data.meta.per_page}
            total={list.data.meta.total}
            onChange={setPage}
          />
        </>
      )}
    </div>
  );
}

/** Finestra di scelta di un'immagine (editor, slide, album), con upload. */
export function MediaPicker({
  onPick,
  onClose,
  title = "Scegli un'immagine",
}: {
  onPick: (media: Media) => void;
  onClose: () => void;
  title?: string;
}) {
  return (
    <Modal title={title} onClose={onClose} wide>
      <UploadButton />
      <MediaGrid onSelect={onPick} />
    </Modal>
  );
}
