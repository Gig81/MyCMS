import { useQueryClient } from '@tanstack/react-query';
import { useRef, useState, type SubmitEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { sendJson, type Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';
import { cx } from '../../shared/cx';
import styles from '../admin.module.css';
import { MediaPicker, UploadButton, thumbUrl } from '../components/MediaLibrary';
import { RichEditor } from '../components/RichEditor';
import { Checkbox, Select, TextInput } from '../fields';
import {
  Button,
  ConfirmButton,
  Notice,
  PageHeader,
  errorMessage,
  fieldErrors,
  formatDateTime,
  useAction,
  useApi,
} from '../ui';
import { hasChanges, useSaveShortcut, useUnsaved } from '../unsaved';

type Album = Schemas['AdminAlbum'];
type AlbumDetail = Schemas['AdminAlbumDetail'];

/** Elenco degli album (A10). */
export function AlbumsPage() {
  const list = useApi<{ data: Album[] }>(['albums'], '/api/admin/albums');
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const remove = useAction(
    (id: number) => sendJson('DELETE', `/api/admin/albums/${String(id)}`),
    ['albums'],
  );
  return (
    <>
      <PageHeader
        title="Album"
        actions={
          <Link className={cx(styles.button, styles.primary)} to="/admin/album/nuovo">
            Nuovo album
          </Link>
        }
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      {list.data !== undefined && (
        <table className={styles.table}>
          <thead>
            <tr>
              <th scope="col">Copertina</th>
              <th scope="col">Album</th>
              <th scope="col">Foto</th>
              <th scope="col">Stato</th>
              <th scope="col">Azioni</th>
            </tr>
          </thead>
          <tbody>
            {list.data.data.map((album) => (
              <tr key={album.id}>
                <td>
                  {album.cover !== null && (
                    <img
                      src={thumbUrl(album.cover)}
                      alt=""
                      width={64}
                      height={64}
                      style={{ objectFit: 'cover' }}
                    />
                  )}
                </td>
                <td>
                  <Link to={`/admin/album/${String(album.id)}`}>{album.title}</Link>
                  <br />
                  <span className={styles.muted}>{album.event_date ?? ''}</span>
                </td>
                <td>{album.photo_count}</td>
                <td>
                  {album.is_published ? 'Pubblicato' : 'Non pubblicato'}
                  {album.access === 'registered' && ' · riservato'}
                </td>
                <td>
                  <div className={styles.row}>
                    <a
                      className={styles.button}
                      href={withBase(album.url)}
                      target="_blank"
                      rel="noopener"
                    >
                      Vedi
                    </a>
                    <ConfirmButton
                      label="Elimina"
                      question={`Eliminare l'album «${album.title}»? Le immagini restano nella media library.`}
                      onConfirm={() => {
                        remove.mutate(album.id, {
                          onSuccess: () => {
                            setNotice({ kind: 'ok', text: `Album «${album.title}» eliminato.` });
                          },
                          onError: (e) => {
                            setNotice({ kind: 'error', text: errorMessage(e) });
                          },
                        });
                      }}
                    />
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </>
  );
}

interface PhotoDraft {
  media_id: number;
  caption: string;
  thumb: string;
  alt: string;
}

/** Foto dell'album: riordino (trascinamento o pulsanti), didascalie, copertina, aggiunta e rimozione. */
function PhotosEditor({ album }: { album: AlbumDetail }) {
  const client = useQueryClient();
  const initial = album.photos.map((p) => ({
    media_id: p.media_id,
    caption: p.caption,
    thumb: thumbUrl(p.image),
    alt: p.image.alt,
  }));
  const [photos, setPhotos] = useState<PhotoDraft[]>(initial);
  const [cover, setCover] = useState<number | null>(album.cover_media_id);
  const [baseline, setBaseline] = useState(() => ({ photos: initial, cover }));
  const release = useUnsaved(hasChanges({ photos, cover }, baseline));
  const [dragged, setDragged] = useState<number | null>(null);
  const [picking, setPicking] = useState(false);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const save = useAction(
    () =>
      sendJson('PUT', `/api/admin/albums/${String(album.id)}/photos`, {
        photos: photos.map(({ media_id, caption }) => ({ media_id, caption })),
        cover_media_id: cover,
      }),
    ['albums', 'album'],
  );
  const move = (from: number, to: number) => {
    if (to < 0 || to >= photos.length) return;
    const next = [...photos];
    const [item] = next.splice(from, 1);
    if (item !== undefined) next.splice(to, 0, item);
    setPhotos(next);
  };

  return (
    <section aria-labelledby="foto-album">
      <h2 id="foto-album">Foto ({photos.length})</h2>
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <div className={styles.toolbar}>
        <UploadButton
          albumId={album.id}
          label="Carica foto nell'album"
          onDone={() => {
            // Le foto caricate sono già nell'album: si ricarica l'elenco dal server.
            void client.invalidateQueries({ queryKey: ['album', album.id] });
          }}
        />
        <Button
          onClick={() => {
            setPicking(true);
          }}
        >
          Aggiungi dalla media library
        </Button>
      </div>
      <ol className={styles.photoList}>
        {photos.map((photo, index) => (
          <li
            key={photo.media_id}
            className={styles.photoRow}
            draggable
            onDragStart={() => {
              setDragged(index);
            }}
            onDragOver={(e) => {
              e.preventDefault();
            }}
            onDrop={(e) => {
              e.preventDefault();
              if (dragged !== null) move(dragged, index);
              setDragged(null);
            }}
          >
            <img src={photo.thumb} alt={photo.alt} />
            <div className={styles.form}>
              <TextInput
                label={`Didascalia della foto ${String(index + 1)}`}
                value={photo.caption}
                maxLength={500}
                onChange={(caption) => {
                  setPhotos(photos.map((p, i) => (i === index ? { ...p, caption } : p)));
                }}
              />
              <label className={styles.check}>
                <input
                  type="radio"
                  name="copertina"
                  checked={cover === photo.media_id}
                  onChange={() => {
                    setCover(photo.media_id);
                  }}
                />
                Copertina
              </label>
            </div>
            <div className={styles.row}>
              <button
                type="button"
                className={styles.iconButton}
                aria-label={`Sposta su la foto ${String(index + 1)}`}
                disabled={index === 0}
                onClick={() => {
                  move(index, index - 1);
                }}
              >
                ↑
              </button>
              <button
                type="button"
                className={styles.iconButton}
                aria-label={`Sposta giù la foto ${String(index + 1)}`}
                disabled={index === photos.length - 1}
                onClick={() => {
                  move(index, index + 1);
                }}
              >
                ↓
              </button>
              <Button
                variant="danger"
                onClick={() => {
                  setPhotos(photos.filter((_, i) => i !== index));
                  if (cover === photo.media_id) setCover(null);
                }}
              >
                Togli
              </Button>
            </div>
          </li>
        ))}
      </ol>
      <div className={styles.toolbar} style={{ marginTop: '1rem' }}>
        <Button
          variant="primary"
          disabled={save.isPending}
          onClick={() => {
            save.mutate(undefined, {
              onSuccess: () => {
                release();
                setBaseline({ photos, cover });
                setNotice({ kind: 'ok', text: 'Foto salvate.' });
              },
              onError: (e) => {
                setNotice({ kind: 'error', text: errorMessage(e) });
              },
            });
          }}
        >
          Salva ordine, didascalie e copertina
        </Button>
      </div>
      {picking && (
        <MediaPicker
          title="Aggiungi foto all'album"
          onClose={() => {
            setPicking(false);
          }}
          onPick={(media) => {
            setPicking(false);
            if (!photos.some((p) => p.media_id === media.id)) {
              setPhotos([
                ...photos,
                { media_id: media.id, caption: '', thumb: thumbUrl(media), alt: media.alt },
              ]);
            }
          }}
        />
      )}
    </section>
  );
}

function AlbumForm({ album }: { album: AlbumDetail | null }) {
  const navigate = useNavigate();
  const [form, setForm] = useState({
    title: album?.title ?? '',
    slug: album?.slug ?? '',
    description_html: album?.description_html ?? '',
    event_date: album?.event_date ?? '',
    access: album?.access ?? 'public',
    is_published: album?.is_published ?? true,
  });
  const [baseline, setBaseline] = useState(form);
  const release = useUnsaved(hasChanges(form, baseline));
  const formRef = useRef<HTMLFormElement>(null);
  useSaveShortcut(formRef);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const save = useAction(() => {
    const payload = { ...form, event_date: form.event_date === '' ? null : form.event_date };
    return album === null
      ? sendJson<AlbumDetail>('POST', '/api/admin/albums', payload)
      : sendJson<AlbumDetail>('PUT', `/api/admin/albums/${String(album.id)}`, payload);
  }, ['albums', 'album']);
  const submit = (event: SubmitEvent) => {
    event.preventDefault();
    save.mutate(undefined, {
      onSuccess: (saved) => {
        setErrors({});
        release();
        setBaseline(form);
        if (album === null) void navigate(`/admin/album/${String(saved.id)}`, { replace: true });
        else setNotice({ kind: 'ok', text: 'Album salvato.' });
      },
      onError: (e) => {
        setErrors(fieldErrors(e));
        setNotice({ kind: 'error', text: errorMessage(e) });
      },
    });
  };
  return (
    <form ref={formRef} className={styles.form} onSubmit={submit} aria-label="Album">
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <TextInput
        label="Titolo"
        required
        value={form.title}
        onChange={(title) => {
          setForm({ ...form, title });
        }}
        error={errors.title}
      />
      <div className={styles.grid2}>
        <TextInput
          label="Slug"
          value={form.slug}
          onChange={(slug) => {
            setForm({ ...form, slug });
          }}
          error={errors.slug}
          hint="Vuoto = generato dal titolo."
        />
        <TextInput
          label="Data dell'evento"
          type="date"
          value={form.event_date}
          onChange={(event_date) => {
            setForm({ ...form, event_date });
          }}
          error={errors.event_date}
        />
        <Select
          label="Accesso"
          value={form.access}
          onChange={(access) => {
            setForm({ ...form, access });
          }}
          options={[
            { value: 'public', label: 'Pubblico' },
            { value: 'registered', label: 'Solo utenti registrati' },
          ]}
        />
      </div>
      <Checkbox
        label="Pubblicato"
        checked={form.is_published}
        onChange={(is_published) => {
          setForm({ ...form, is_published });
        }}
      />
      <RichEditor
        label="Descrizione"
        value={form.description_html}
        onChange={(description_html) => {
          setForm({ ...form, description_html });
        }}
      />
      <div className={styles.actions}>
        <Button type="submit" variant="primary" disabled={save.isPending}>
          Salva
        </Button>
        {album !== null && (
          <a className={styles.button} href={withBase(album.url)} target="_blank" rel="noopener">
            Vedi sul sito
          </a>
        )}
        <Link to="/admin/album">Torna all'elenco</Link>
      </div>
      {album !== null && (
        <p className={styles.hint}>Ultima modifica: {formatDateTime(album.updated_at)}</p>
      )}
    </form>
  );
}

/** Creazione e modifica di un album con le sue foto (A10). */
export function AlbumEditPage() {
  const { id } = useParams();
  const album = useApi<AlbumDetail>(
    ['album', Number(id)],
    id === undefined ? null : `/api/admin/albums/${id}`,
  );
  return (
    <>
      <PageHeader title={id === undefined ? 'Nuovo album' : 'Modifica album'} />
      {album.isError && <Notice kind="error">{errorMessage(album.error)}</Notice>}
      {id === undefined && <AlbumForm album={null} />}
      {album.data !== undefined && (
        <>
          <AlbumForm key={album.data.id} album={album.data} />
          <PhotosEditor
            key={album.data.photos.map((p) => p.media_id).join(',')}
            album={album.data}
          />
        </>
      )}
    </>
  );
}
