import { useState } from 'react';
import type { Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import { Checkbox, TextInput } from '../fields';
import { Button, useApi } from '../ui';
import { MediaPicker, MediaThumb, type MediaKind } from './MediaLibrary';
import { RichEditor } from './RichEditor';

export type BlockType = Schemas['BlockType'];
export type BlockConfig = Schemas['BlockConfig'];

/** Contenuto di un blocco o di un widget della colonna destra (A11, A18, P21). */
export interface BlockContent {
  type: BlockType;
  config: BlockConfig;
  content_html: string;
}

export const BLOCK_TYPE_LABELS: Record<BlockType, string> = {
  html: 'Testo',
  latest_articles: 'Ultimi articoli',
  login: 'Accesso',
  social_links: 'Profili social',
  iframe: 'Iframe (mappa, video esterno…)',
  audio: 'Audio',
  video: 'Video',
  image: 'Immagine',
  gallery: 'Galleria di immagini',
  visit_counter: 'Contatore visite',
};

export function defaultConfig(type: BlockType): BlockConfig {
  switch (type) {
    case 'latest_articles':
      return { count: 5, category_ids: [] };
    case 'iframe':
      return { url: '', height: 360 };
    case 'audio':
      return { media_id: null, url: '', caption: '' };
    case 'video':
      return { media_id: null, url: '', caption: '', poster_media_id: null };
    case 'image':
      return { media_id: null, caption: '', link: '' };
    case 'gallery':
      return { media_ids: [] };
    case 'visit_counter':
      return { show_page: true, show_total: true, show_countries: true };
    default:
      return {};
  }
}

/** Media scelto dalla media library: anteprima, nome e pulsanti per cambiarlo o toglierlo. */
function MediaChoice({
  label,
  kind,
  id,
  onChange,
  error,
}: {
  label: string;
  kind: MediaKind;
  id: number | null | undefined;
  onChange: (id: number | null) => void;
  error?: string;
}) {
  const [picking, setPicking] = useState(false);
  const media = useApi<Schemas['MediaDetail']>(
    ['media', 'detail', id ?? 0],
    id === null || id === undefined ? null : `/api/admin/media/${String(id)}`,
  );
  return (
    <div className={styles.field}>
      <span>{label}</span>
      {id !== null && id !== undefined && media.data !== undefined && (
        <div className={styles.mediaChoice}>
          <MediaThumb media={media.data} />
          <span>{media.data.original_name}</span>
        </div>
      )}
      <div className={styles.row}>
        <Button
          onClick={() => {
            setPicking(true);
          }}
        >
          {id === null || id === undefined ? 'Scegli dalla media library' : 'Cambia'}
        </Button>
        {id !== null && id !== undefined && (
          <Button
            onClick={() => {
              onChange(null);
            }}
          >
            Togli
          </Button>
        )}
      </div>
      {error !== undefined && <p className={styles.warning}>{error}</p>}
      {picking && (
        <MediaPicker
          kind={kind}
          onClose={() => {
            setPicking(false);
          }}
          onPick={(m) => {
            onChange(m.id);
            setPicking(false);
          }}
        />
      )}
    </div>
  );
}

function GalleryChoice({
  ids,
  onChange,
  error,
}: {
  ids: number[];
  onChange: (ids: number[]) => void;
  error?: string;
}) {
  const [picking, setPicking] = useState(false);
  const move = (index: number, delta: number) => {
    const next = [...ids];
    const [item] = next.splice(index, 1);
    if (item !== undefined) next.splice(index + delta, 0, item);
    onChange(next);
  };
  return (
    <fieldset className={styles.card}>
      <legend>Immagini ({ids.length} di 30)</legend>
      <ol className={styles.galleryList}>
        {ids.map((id, i) => (
          <li key={id}>
            <GalleryItem id={id} />
            <div className={styles.row}>
              <Button
                disabled={i === 0}
                onClick={() => {
                  move(i, -1);
                }}
                aria-label="Sposta prima"
              >
                ↑
              </Button>
              <Button
                disabled={i === ids.length - 1}
                onClick={() => {
                  move(i, 1);
                }}
                aria-label="Sposta dopo"
              >
                ↓
              </Button>
              <Button
                onClick={() => {
                  onChange(ids.filter((x) => x !== id));
                }}
              >
                Togli
              </Button>
            </div>
          </li>
        ))}
      </ol>
      {error !== undefined && <p className={styles.warning}>{error}</p>}
      <Button
        disabled={ids.length >= 30}
        onClick={() => {
          setPicking(true);
        }}
      >
        Aggiungi immagine
      </Button>
      {picking && (
        <MediaPicker
          kind="image"
          onClose={() => {
            setPicking(false);
          }}
          onPick={(m) => {
            if (!ids.includes(m.id)) onChange([...ids, m.id]);
            setPicking(false);
          }}
        />
      )}
    </fieldset>
  );
}

function GalleryItem({ id }: { id: number }) {
  const media = useApi<Schemas['MediaDetail']>(
    ['media', 'detail', id],
    `/api/admin/media/${String(id)}`,
  );
  return media.data === undefined ? (
    <span>#{id}</span>
  ) : (
    <span className={styles.mediaChoice}>
      <MediaThumb media={media.data} />
      <span>{media.data.alt !== '' ? media.data.alt : media.data.original_name}</span>
    </span>
  );
}

/** Sorgente di audio e video: file della media library oppure indirizzo esterno (P19). */
function SourceFields({
  kind,
  value,
  onChange,
  error,
}: {
  kind: 'audio' | 'video';
  value: BlockConfig;
  onChange: (config: BlockConfig) => void;
  error: (field: string) => string | undefined;
}) {
  const [external, setExternal] = useState(value.url !== undefined && value.url !== '');
  return (
    <>
      <fieldset className={styles.inlineChoice}>
        <legend>Sorgente</legend>
        <label className={styles.check}>
          <input
            type="radio"
            checked={!external}
            onChange={() => {
              setExternal(false);
              onChange({ ...value, url: '' });
            }}
          />
          Media library
        </label>
        <label className={styles.check}>
          <input
            type="radio"
            checked={external}
            onChange={() => {
              setExternal(true);
              onChange({ ...value, media_id: null });
            }}
          />
          Indirizzo esterno
        </label>
      </fieldset>
      {external ? (
        <TextInput
          label={kind === 'audio' ? 'Indirizzo del file audio' : 'Indirizzo del file video'}
          type="url"
          placeholder="https://"
          value={value.url ?? ''}
          onChange={(url) => {
            onChange({ ...value, url });
          }}
          error={error('config.url')}
          hint="Solo https e da un host in Impostazioni → Contenuti → «Host ammessi per audio e video». Per YouTube o Vimeo usa un blocco Iframe."
        />
      ) : (
        <MediaChoice
          label={kind === 'audio' ? 'File audio' : 'File video'}
          kind={kind}
          id={value.media_id}
          onChange={(media_id) => {
            onChange({ ...value, media_id });
          }}
          error={error('config.media_id')}
        />
      )}
    </>
  );
}

/**
 * Campi del contenuto di un blocco secondo il tipo. `errorPrefix` serve per gli errori dei widget della
 * colonna destra ("sidebar.blocks.2.").
 */
export function BlockContentFields({
  value,
  onChange,
  errors,
  errorPrefix = '',
}: {
  value: BlockContent;
  onChange: (value: BlockContent) => void;
  errors: Record<string, string>;
  errorPrefix?: string;
}) {
  const categories = useApi<{ data: Schemas['AdminCategory'][] }>(
    ['categories'],
    value.type === 'latest_articles' ? '/api/admin/categories' : null,
  );
  const error = (field: string) => errors[errorPrefix + field];
  const config = value.config;
  const setConfig = (next: BlockConfig) => {
    onChange({ ...value, config: next });
  };

  switch (value.type) {
    case 'html':
      return (
        <>
          <RichEditor
            label="Contenuto"
            value={value.content_html}
            onChange={(content_html) => {
              onChange({ ...value, content_html });
            }}
          />
          {error('content_html') !== undefined && (
            <p className={styles.warning}>{error('content_html')}</p>
          )}
        </>
      );
    case 'latest_articles':
      return (
        <>
          <TextInput
            label="Numero di articoli"
            type="number"
            min={1}
            max={20}
            value={String(config.count ?? 5)}
            onChange={(count) => {
              setConfig({ ...config, count: Number(count) });
            }}
            error={error('config.count')}
          />
          <fieldset className={styles.card}>
            <legend>Categorie (nessuna = tutte)</legend>
            {categories.data?.data.map((c) => (
              <Checkbox
                key={c.id}
                label={`${'— '.repeat(c.path.split('/').length - 1)}${c.title}`}
                checked={(config.category_ids ?? []).includes(c.id)}
                onChange={(checked) => {
                  const ids = config.category_ids ?? [];
                  setConfig({
                    ...config,
                    category_ids: checked ? [...ids, c.id] : ids.filter((id) => id !== c.id),
                  });
                }}
              />
            ))}
          </fieldset>
        </>
      );
    case 'iframe':
      return (
        <div className={styles.grid2}>
          <TextInput
            label="Indirizzo"
            type="url"
            placeholder="https://"
            required
            value={config.url ?? ''}
            onChange={(url) => {
              setConfig({ ...config, url });
            }}
            error={error('config.url')}
            hint="Solo https e da un host in Impostazioni → Contenuti → «Host ammessi negli iframe»."
          />
          <TextInput
            label="Altezza (px)"
            type="number"
            min={100}
            max={1200}
            value={String(config.height ?? 360)}
            onChange={(height) => {
              setConfig({ ...config, height: Number(height) });
            }}
            error={error('config.height')}
          />
        </div>
      );
    case 'audio':
    case 'video':
      return (
        <>
          <SourceFields kind={value.type} value={config} onChange={setConfig} error={error} />
          {value.type === 'video' && (
            <MediaChoice
              label="Immagine di anteprima (facoltativa)"
              kind="image"
              id={config.poster_media_id}
              onChange={(poster_media_id) => {
                setConfig({ ...config, poster_media_id });
              }}
              error={error('config.poster_media_id')}
            />
          )}
          <TextInput
            label="Didascalia"
            value={config.caption ?? ''}
            maxLength={300}
            onChange={(caption) => {
              setConfig({ ...config, caption });
            }}
            error={error('config.caption')}
          />
        </>
      );
    case 'image':
      return (
        <>
          <MediaChoice
            label="Immagine"
            kind="image"
            id={config.media_id}
            onChange={(media_id) => {
              setConfig({ ...config, media_id });
            }}
            error={error('config.media_id')}
          />
          <div className={styles.grid2}>
            <TextInput
              label="Didascalia"
              value={config.caption ?? ''}
              maxLength={300}
              onChange={(caption) => {
                setConfig({ ...config, caption });
              }}
              error={error('config.caption')}
            />
            <TextInput
              label="Link (facoltativo)"
              placeholder="/moto oppure https://…"
              value={config.link ?? ''}
              onChange={(link) => {
                setConfig({ ...config, link });
              }}
              error={error('config.link')}
            />
          </div>
        </>
      );
    case 'gallery':
      return (
        <GalleryChoice
          ids={config.media_ids ?? []}
          onChange={(media_ids) => {
            setConfig({ ...config, media_ids });
          }}
          error={error('config.media_ids')}
        />
      );
    case 'visit_counter':
      return (
        <>
          <Checkbox
            label="Visite di questa pagina"
            checked={config.show_page ?? true}
            onChange={(show_page) => {
              setConfig({ ...config, show_page });
            }}
          />
          <Checkbox
            label="Visitatori del sito"
            checked={config.show_total ?? true}
            onChange={(show_total) => {
              setConfig({ ...config, show_total });
            }}
          />
          <Checkbox
            label="Paesi dei visitatori"
            checked={config.show_countries ?? true}
            onChange={(show_countries) => {
              setConfig({ ...config, show_countries });
            }}
          />
          <p className={styles.hint}>
            Il conteggio si gestisce in Visite (azzeramento) ed è attivo anche se il blocco non è
            pubblicato.
          </p>
        </>
      );
    default:
      return null;
  }
}
