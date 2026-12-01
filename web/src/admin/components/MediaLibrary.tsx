import { useQueryClient } from '@tanstack/react-query';
import { useRef, useState } from 'react';
import type { Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';
import { cx } from '../../shared/cx';
import styles from '../admin.module.css';
import { Button, Modal, Pager, useApi, useDebounced } from '../ui';
import { runUploadQueue, uploadMedia, type QueueItem } from '../upload';

type Media = Schemas['Media'];
export type MediaKind = Schemas['MediaKind'];

/** Tipi di file accettati dal selettore, per tipo di media (M1, M7). */
const ACCEPT: Record<MediaKind, string> = {
  image: 'image/jpeg,image/png,image/gif,image/webp',
  audio:
    'audio/mpeg,audio/wav,audio/x-wav,audio/ogg,audio/mp4,audio/x-m4a,audio/aac,audio/flac,.mp3,.wav,.ogg,.oga,.m4a,.aac,.flac',
  video: 'video/mp4,video/webm,.mp4,.m4v,.webm',
};

export const KIND_LABELS: Record<MediaKind, string> = {
  image: 'Immagini',
  audio: 'Audio',
  video: 'Video',
};

/** Miniatura di un'immagine; stringa vuota per audio e video (che non hanno varianti). */
export function thumbUrl(media: {
  variants: { thumb?: { urls: Record<string, string> } };
}): string {
  const variant = media.variants.thumb;
  return variant === undefined ? '' : withBase(Object.values(variant.urls)[0] ?? '');
}

/** Anteprima nella griglia: la miniatura per le immagini, un'icona per audio e video. */
export function MediaThumb({ media }: { media: Media }) {
  if (media.kind === 'image') {
    return <img src={thumbUrl(media)} alt="" loading="lazy" />;
  }
  return (
    <span className={styles.mediaIcon} aria-hidden="true">
      {media.kind === 'audio' ? '♪' : '▶'}
      <small>{media.mime.split('/')[1]?.toUpperCase()}</small>
    </span>
  );
}

/** Upload multiplo con coda (M2) e stato per file. */
export function UploadButton({
  albumId,
  onDone,
  kinds = ['image'],
  label,
}: {
  albumId?: number;
  onDone?: (items: QueueItem[]) => void;
  /** Tipi di file accettati (gli album solo immagini). */
  kinds?: MediaKind[];
  label?: string;
}) {
  const input = useRef<HTMLInputElement>(null);
  const client = useQueryClient();
  const [queue, setQueue] = useState<QueueItem[]>([]);
  const text =
    label ??
    (kinds.length === 1 && kinds[0] === 'image'
      ? 'Carica immagini'
      : kinds.length === 1 && kinds[0] === 'audio'
        ? 'Carica audio'
        : kinds.length === 1 && kinds[0] === 'video'
          ? 'Carica video'
          : 'Carica file');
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
        accept={kinds.map((kind) => ACCEPT[kind]).join(',')}
        multiple
        hidden
        aria-label={text}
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
        {text}
      </Button>
      {queue.length > 0 && (
        <div role="status" aria-live="polite">
          <p className={styles.muted}>
            {busy
              ? `Caricamento: ${String(done)} di ${String(queue.length)}…`
              : `Caricati ${String(done)} di ${String(queue.length)}.`}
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

/**
 * Griglia della media library con ricerca e paginazione; `onSelect` riceve il media scelto. Con `kind`
 * mostra solo quel tipo, altrimenti offre il filtro per tipo.
 */
export function MediaGrid({
  onSelect,
  selectedId,
  kind,
}: {
  onSelect: (media: Media) => void;
  selectedId?: number;
  kind?: MediaKind;
}) {
  const [q, setQ] = useState('');
  const [unused, setUnused] = useState(false);
  const [filter, setFilter] = useState<MediaKind | ''>('');
  const [page, setPage] = useState(1);
  const query = useDebounced(q);
  const activeKind = kind ?? filter;
  const list = useApi<{ data: Media[]; meta: Schemas['PageMeta'] }>(
    ['media', query, unused, activeKind, page],
    `/api/admin/media?page=${String(page)}&q=${encodeURIComponent(query)}${unused ? '&unused=1' : ''}${activeKind === '' ? '' : `&kind=${activeKind}`}`,
  );
  return (
    <div>
      <div className={styles.toolbar}>
        <input
          className={styles.input}
          style={{ maxWidth: '20rem' }}
          type="search"
          placeholder="Cerca per nome o testo alternativo"
          aria-label="Cerca nella media library"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
        />
        {kind === undefined && (
          <select
            className={styles.input}
            style={{ maxWidth: '10rem' }}
            aria-label="Tipo di media"
            value={filter}
            onChange={(e) => {
              setFilter(e.target.value as MediaKind | '');
              setPage(1);
            }}
          >
            <option value="">Tutti i tipi</option>
            {(Object.keys(KIND_LABELS) as MediaKind[]).map((k) => (
              <option key={k} value={k}>
                {KIND_LABELS[k]}
              </option>
            ))}
          </select>
        )}
        <label className={styles.check}>
          <input
            type="checkbox"
            checked={unused}
            onChange={(e) => {
              setUnused(e.target.checked);
              setPage(1);
            }}
          />
          Solo non usati
        </label>
      </div>
      {list.data !== undefined && (
        <>
          {list.data.data.length === 0 && <p className={styles.muted}>Nessun elemento.</p>}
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
                  <MediaThumb media={media} />
                  <span>{media.original_name}</span>
                  {media.alt === '' ? (
                    media.kind === 'image' && (
                      <span className={styles.warning}>Manca il testo alternativo</span>
                    )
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

/** Finestra di scelta di un media (editor, slide, album, widget), con upload. */
export function MediaPicker({
  onPick,
  onClose,
  kind = 'image',
  title,
}: {
  onPick: (media: Media) => void;
  onClose: () => void;
  kind?: MediaKind;
  title?: string;
}) {
  const defaultTitle =
    kind === 'image'
      ? "Scegli un'immagine"
      : kind === 'audio'
        ? 'Scegli un audio'
        : 'Scegli un video';
  return (
    <Modal title={title ?? defaultTitle} onClose={onClose} wide>
      <UploadButton kinds={[kind]} />
      <MediaGrid onSelect={onPick} kind={kind} />
    </Modal>
  );
}
