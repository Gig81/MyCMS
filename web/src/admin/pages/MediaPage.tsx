import { useState } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';
import styles from '../admin.module.css';
import { MediaGrid, UploadButton, thumbUrl } from '../components/MediaLibrary';
import { TextInput } from '../fields';
import {
  Button,
  ConfirmButton,
  Notice,
  PageHeader,
  errorMessage,
  formatDateTime,
  useAction,
  useApi,
} from '../ui';

type MediaDetail = Schemas['MediaDetail'];

const USAGE_LABELS: Record<string, string> = {
  article: 'Articolo',
  block: 'Blocco',
  menu_item: 'Pagina (voce di menu)',
  settings: 'Impostazioni',
  album: 'Album',
  album_cover: "Copertina dell'album",
};

function MediaDetailPanel({ id, onDeleted }: { id: number; onDeleted: (text: string) => void }) {
  const detail = useApi<MediaDetail>(['media', 'detail', id], `/api/admin/media/${String(id)}`);
  const [alt, setAlt] = useState<string | null>(null);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const save = useAction(
    (value: string) => sendJson('PUT', `/api/admin/media/${String(id)}`, { alt: value }),
    ['media'],
  );
  const remove = useAction(() => sendJson('DELETE', `/api/admin/media/${String(id)}`), ['media']);
  const media = detail.data;
  if (media === undefined) {
    return <p role="status">Caricamento…</p>;
  }
  const value = alt ?? media.alt;
  return (
    <section className={styles.card} aria-label="Dettaglio del media">
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      {media.kind === 'image' && <img src={thumbUrl(media)} alt="" style={{ maxWidth: '100%' }} />}
      {media.kind === 'audio' && (
        <audio controls preload="metadata" src={withBase(media.url)} style={{ width: '100%' }} />
      )}
      {media.kind === 'video' && (
        <video controls preload="metadata" src={withBase(media.url)} style={{ maxWidth: '100%' }} />
      )}
      <p>
        <strong>{media.original_name}</strong>
        <br />
        <span className={styles.muted}>
          {media.kind === 'image' ? `${String(media.width)} × ${String(media.height)} px · ` : ''}
          {Math.round(media.bytes / 1024)} KB · {formatDateTime(media.created_at)}
        </span>
      </p>
      <form
        className={styles.form}
        aria-label="Testo alternativo"
        onSubmit={(e) => {
          e.preventDefault();
          save.mutate(value, {
            onSuccess: () => {
              setNotice({ kind: 'ok', text: 'Testo alternativo salvato.' });
            },
            onError: (err) => {
              setNotice({ kind: 'error', text: errorMessage(err) });
            },
          });
        }}
      >
        <TextInput
          label="Testo alternativo"
          value={value}
          onChange={setAlt}
          hint={
            value === '' && media.kind === 'image' ? (
              <span className={styles.warning}>
                Manca: descrivi l'immagine per chi non la vede (§9.4).
              </span>
            ) : undefined
          }
        />
        <Button type="submit" variant="primary">
          Salva
        </Button>
      </form>
      <h3>Utilizzi</h3>
      {media.usages.length === 0 ? (
        <p className={styles.muted}>Non usato.</p>
      ) : (
        <ul>
          {media.usages.map((u) => (
            <li key={`${u.entity_type}-${String(u.entity_id)}`}>
              {USAGE_LABELS[u.entity_type] ?? u.entity_type}:{' '}
              {u.title !== '' ? u.title : `#${String(u.entity_id)}`}
            </li>
          ))}
        </ul>
      )}
      <div className={styles.row}>
        <a className={styles.button} href={withBase(media.url)} target="_blank" rel="noopener">
          Apri l'originale
        </a>
        <ConfirmButton
          label="Elimina"
          disabled={media.usages.length > 0}
          question={`Eliminare «${media.original_name}» e i suoi file?`}
          onConfirm={() => {
            remove.mutate(undefined, {
              onSuccess: () => {
                onDeleted(`«${media.original_name}» eliminato.`);
              },
              onError: (err) => {
                setNotice({ kind: 'error', text: errorMessage(err) });
              },
            });
          }}
        />
      </div>
      {media.usages.length > 0 && (
        <p className={styles.hint}>Un media in uso non si può eliminare.</p>
      )}
    </section>
  );
}

/** Media library (A9): griglia con ricerca, upload multiplo, alt, utilizzi, eliminazione. */
export function MediaPage() {
  const [selected, setSelected] = useState<number | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  return (
    <>
      <PageHeader title="Media" actions={<UploadButton kinds={['image', 'audio', 'video']} />} />
      {notice !== null && <Notice>{notice}</Notice>}
      <div
        className={styles.cards}
        style={{ gridTemplateColumns: 'minmax(0, 2fr) minmax(16rem, 1fr)', alignItems: 'start' }}
      >
        <MediaGrid
          selectedId={selected ?? undefined}
          onSelect={(m) => {
            setSelected(m.id);
          }}
        />
        {selected === null ? (
          <p className={styles.muted}>Seleziona un elemento per vederne i dettagli.</p>
        ) : (
          <MediaDetailPanel
            key={selected}
            id={selected}
            onDeleted={(text) => {
              setSelected(null);
              setNotice(text);
            }}
          />
        )}
      </div>
    </>
  );
}
