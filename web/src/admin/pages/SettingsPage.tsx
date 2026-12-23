import { useRef, useState, type SubmitEvent } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import { MediaPicker, thumbUrl } from '../components/MediaLibrary';
import { RichEditor } from '../components/RichEditor';
import { Select, TextArea, TextInput } from '../fields';
import { Button, Notice, PageHeader, errorMessage, fieldErrors, useAction, useApi } from '../ui';
import { hasChanges, useSaveShortcut, useUnsaved } from '../unsaved';

type Settings = Schemas['Settings'];
type Slide = Schemas['HomeSlide'] & { thumb?: string };
type Social = Schemas['SocialLink'];

const NETWORKS: Social['network'][] = [
  'qrz',
  'eqsl',
  'facebook',
  'instagram',
  'linkedin',
  'github',
  'telegram',
  'other',
];

function move<T>(list: T[], from: number, to: number): T[] {
  if (to < 0 || to >= list.length) return list;
  const next = [...list];
  const [item] = next.splice(from, 1);
  if (item !== undefined) next.splice(to, 0, item);
  return next;
}

/** Le slide senza la miniatura, che serve solo al form. */
function slideValues(slides: Slide[]) {
  return slides.map(({ media_id, title, link }) => ({ media_id, title, link }));
}

function SettingsForm({
  initial,
  slideThumbs,
}: {
  initial: Settings;
  slideThumbs: Map<number, string>;
}) {
  const [form, setForm] = useState<Settings>(initial);
  const [slides, setSlides] = useState<Slide[]>(
    initial['home.slides'].map((s) => ({ ...s, thumb: slideThumbs.get(s.media_id) })),
  );
  const [baseline, setBaseline] = useState(() => ({ form: initial, slides: slideValues(slides) }));
  const [picking, setPicking] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const formRef = useRef<HTMLFormElement>(null);
  useUnsaved(hasChanges({ form, slides: slideValues(slides) }, baseline));
  useSaveShortcut(formRef);
  const save = useAction(
    (payload: Partial<Settings>) => sendJson<Settings>('PUT', '/api/admin/settings', payload),
    ['settings'],
  );
  const set =
    <K extends keyof Settings>(key: K) =>
    (value: Settings[K]) => {
      setForm((f) => ({ ...f, [key]: value }));
    };
  const hosts =
    (key: 'content.iframe_hosts' | 'content.image_hosts' | 'content.media_hosts') =>
    (text: string) => {
      set(key)(text.split(/[\s,]+/).filter((h) => h !== ''));
    };

  const submit = (event: SubmitEvent) => {
    event.preventDefault();
    const payload = {
      ...form,
      'home.slides': slideValues(slides),
    };
    save.mutate(payload, {
      onSuccess: (saved) => {
        setErrors({});
        setForm(saved);
        setBaseline({ form: saved, slides: slideValues(slides) });
        setNotice({ kind: 'ok', text: 'Impostazioni salvate.' });
      },
      onError: (e) => {
        setErrors(fieldErrors(e));
        setNotice({ kind: 'error', text: errorMessage(e) });
      },
    });
  };

  return (
    <form ref={formRef} className={styles.form} onSubmit={submit} aria-label="Impostazioni">
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <h2>Sito</h2>
      <TextInput
        label="Titolo del sito"
        required
        value={form['site.title']}
        onChange={set('site.title')}
        error={errors['site.title']}
      />
      <TextInput
        label="Sottotitolo"
        value={form['site.tagline']}
        onChange={set('site.tagline')}
        error={errors['site.tagline']}
      />
      <TextArea
        label="Descrizione predefinita (SEO)"
        rows={2}
        value={form['seo.default_description']}
        onChange={set('seo.default_description')}
        error={errors['seo.default_description']}
      />
      <RichEditor
        label="Testo del footer"
        value={form['site.footer_html']}
        onChange={set('site.footer_html')}
      />

      <h2>Slide della home</h2>
      {errors['home.slides'] !== undefined && <Notice kind="error">{errors['home.slides']}</Notice>}
      <ol className={styles.photoList}>
        {slides.map((slide, index) => (
          <li key={`${String(slide.media_id)}-${String(index)}`} className={styles.photoRow}>
            {slide.thumb !== undefined ? <img src={slide.thumb} alt="" /> : <span />}
            <div className={styles.form}>
              <TextInput
                label={`Titolo della slide ${String(index + 1)}`}
                value={slide.title}
                onChange={(title) => {
                  setSlides(slides.map((s, i) => (i === index ? { ...s, title } : s)));
                }}
              />
              <TextInput
                label="Link (facoltativo)"
                placeholder="/percorso o https://"
                value={slide.link}
                onChange={(link) => {
                  setSlides(slides.map((s, i) => (i === index ? { ...s, link } : s)));
                }}
              />
            </div>
            <div className={styles.row}>
              <button
                type="button"
                className={styles.iconButton}
                aria-label="Sposta su"
                disabled={index === 0}
                onClick={() => {
                  setSlides(move(slides, index, index - 1));
                }}
              >
                ↑
              </button>
              <button
                type="button"
                className={styles.iconButton}
                aria-label="Sposta giù"
                disabled={index === slides.length - 1}
                onClick={() => {
                  setSlides(move(slides, index, index + 1));
                }}
              >
                ↓
              </button>
              <Button
                variant="danger"
                onClick={() => {
                  setSlides(slides.filter((_, i) => i !== index));
                }}
              >
                Togli
              </Button>
            </div>
          </li>
        ))}
      </ol>
      <Button
        onClick={() => {
          setPicking(true);
        }}
      >
        Aggiungi una slide
      </Button>

      <h2>Contenuti</h2>
      <TextInput
        label="Host ammessi negli iframe"
        value={form['content.iframe_hosts'].join(', ')}
        onChange={hosts('content.iframe_hosts')}
        error={errors['content.iframe_hosts']}
        hint="Solo il dominio, separati da virgole (es. www.youtube-nocookie.com, player.vimeo.com). Solo https."
      />
      <TextInput
        label="Host ammessi per le immagini esterne"
        value={form['content.image_hosts'].join(', ')}
        onChange={hosts('content.image_hosts')}
        error={errors['content.image_hosts']}
        hint="Vuoto = solo immagini della media library."
      />
      <TextInput
        label="Host ammessi per audio e video"
        value={form['content.media_hosts'].join(', ')}
        onChange={hosts('content.media_hosts')}
        error={errors['content.media_hosts']}
        hint="Domini da cui il sito può riprodurre file audio e video esterni (solo https, es. archive.org). Vuoto = solo file della media library. Un indirizzo da un host non elencato viene rifiutato al salvataggio."
      />

      <h2>Profili social</h2>
      {errors['social.links'] !== undefined && (
        <Notice kind="error">{errors['social.links']}</Notice>
      )}
      <ol className={styles.photoList}>
        {form['social.links'].map((link, index) => (
          <li key={index} className={styles.card}>
            <div className={styles.grid2}>
              <Select
                label="Rete"
                value={link.network}
                onChange={(network) => {
                  set('social.links')(
                    form['social.links'].map((l, i) => (i === index ? { ...l, network } : l)),
                  );
                }}
                options={NETWORKS.map((n) => ({ value: n, label: n }))}
              />
              <TextInput
                label="Indirizzo"
                type="url"
                placeholder="https://"
                value={link.url}
                onChange={(url) => {
                  set('social.links')(
                    form['social.links'].map((l, i) => (i === index ? { ...l, url } : l)),
                  );
                }}
              />
              <TextInput
                label="Etichetta"
                value={link.label}
                onChange={(label) => {
                  set('social.links')(
                    form['social.links'].map((l, i) => (i === index ? { ...l, label } : l)),
                  );
                }}
              />
            </div>
            <div className={styles.row}>
              <button
                type="button"
                className={styles.iconButton}
                aria-label="Sposta su"
                disabled={index === 0}
                onClick={() => {
                  set('social.links')(move(form['social.links'], index, index - 1));
                }}
              >
                ↑
              </button>
              <button
                type="button"
                className={styles.iconButton}
                aria-label="Sposta giù"
                disabled={index === form['social.links'].length - 1}
                onClick={() => {
                  set('social.links')(move(form['social.links'], index, index + 1));
                }}
              >
                ↓
              </button>
              <Button
                variant="danger"
                onClick={() => {
                  set('social.links')(form['social.links'].filter((_, i) => i !== index));
                }}
              >
                Togli
              </Button>
            </div>
          </li>
        ))}
      </ol>
      <Button
        onClick={() => {
          set('social.links')([
            ...form['social.links'],
            { network: 'other', url: 'https://', label: '' },
          ]);
        }}
      >
        Aggiungi un profilo
      </Button>

      <h2>Contatti</h2>
      <TextInput
        label="Email che riceve i messaggi"
        type="email"
        value={form['contact.recipient_email']}
        onChange={set('contact.recipient_email')}
        error={errors['contact.recipient_email']}
      />
      <TextInput
        label="Conservazione dei messaggi (mesi)"
        type="number"
        min={1}
        max={120}
        value={String(form['contact.retention_months'])}
        onChange={(v) => {
          set('contact.retention_months')(Number(v));
        }}
        error={errors['contact.retention_months']}
      />
      <RichEditor
        label="Testo introduttivo dei contatti"
        value={form['contact.intro_html']}
        onChange={set('contact.intro_html')}
      />
      <RichEditor
        label="Informativa sulla privacy del form"
        value={form['contact.privacy_html']}
        onChange={set('contact.privacy_html')}
      />

      <div className={styles.actions}>
        <Button type="submit" variant="primary" disabled={save.isPending}>
          Salva le impostazioni
        </Button>
      </div>
      {picking && (
        <MediaPicker
          title="Immagine della slide"
          onClose={() => {
            setPicking(false);
          }}
          onPick={(media) => {
            setPicking(false);
            setSlides([
              ...slides,
              { media_id: media.id, title: '', link: '', thumb: thumbUrl(media) },
            ]);
          }}
        />
      )}
    </form>
  );
}

/** Impostazioni (A14, A17). */
export function SettingsPage() {
  const settings = useApi<Settings>(['settings'], '/api/admin/settings');
  const site = useApi<Schemas['Site']>(['site-for-slides'], '/api/site');
  const thumbs = new Map(
    (site.data?.settings.home_slides ?? []).map((s) => [s.media_id, thumbUrl(s.image)]),
  );
  return (
    <>
      <PageHeader title="Impostazioni" />
      {settings.isError && <Notice kind="error">{errorMessage(settings.error)}</Notice>}
      {settings.data !== undefined && site.data !== undefined && (
        <SettingsForm initial={settings.data} slideThumbs={thumbs} />
      )}
    </>
  );
}
