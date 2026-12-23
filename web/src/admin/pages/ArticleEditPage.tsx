import { useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState, type SubmitEvent } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router';
import { sendJson, type Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';
import { cx } from '../../shared/cx';
import { trackHeight } from '../../shared/trackHeight';
import styles from '../admin.module.css';
import { joinReadMore, splitReadMore } from '../components/editorNodes';
import { RichEditor } from '../components/RichEditor';
import { TagPicker, type TagRef } from '../components/TagPicker';
import { readDraft, removeDraft, writeDraft } from '../draft';
import { Checkbox, Select, TextArea, TextInput } from '../fields';
import {
  Button,
  Notice,
  PageHeader,
  errorMessage,
  fieldErrors,
  formatDateTime,
  useApi,
} from '../ui';
import { hasChanges, useSaveShortcut, useUnsaved } from '../unsaved';
import { DEFAULT_SIDEBAR, SidebarEditor, type SidebarValue } from '../components/SidebarEditor';

type Article = Schemas['AdminArticle'];
type Category = Schemas['AdminCategory'];

interface FormState {
  title: string;
  slug: string;
  category_id: string;
  html: string;
  status: Schemas['ArticleStatus'];
  is_featured: boolean;
  access: Schemas['Access'];
  published_at: string;
  meta_description: string;
  tags: { ref: TagRef; title: string }[];
  sidebar: SidebarValue;
}

/** ISO UTC → valore di <input type="datetime-local"> nell'ora del browser. */
function toLocalInput(iso: string | null): string {
  if (iso === null) return '';
  const date = new Date(iso);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${String(date.getFullYear())}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function fromArticle(article: Article): FormState {
  return {
    title: article.title,
    slug: article.slug,
    category_id: String(article.category_id),
    html: joinReadMore(article.intro_html, article.body_html),
    status: article.status === 'trashed' ? 'draft' : article.status,
    is_featured: article.is_featured,
    access: article.access,
    published_at: toLocalInput(article.published_at),
    meta_description: article.meta_description,
    tags: article.tags.map((t) => ({ ref: t.id, title: t.title })),
    sidebar: article.sidebar,
  };
}

const EMPTY: FormState = {
  title: '',
  slug: '',
  category_id: '',
  html: '',
  status: 'draft',
  is_featured: false,
  access: 'public',
  published_at: '',
  meta_description: '',
  tags: [],
  sidebar: DEFAULT_SIDEBAR,
};

/** I pulsanti restano in fondo alla finestra: l'altezza serve a scroll-padding (admin.module.css). */
const trackActionsHeight = trackHeight('--admin-actions-height');

function ArticleForm({
  article,
  categories,
  iframeHosts,
}: {
  article: Article | null;
  categories: Category[];
  iframeHosts: string[];
}) {
  const navigate = useNavigate();
  const client = useQueryClient();
  const [initial] = useState<FormState>(() =>
    article === null
      ? { ...EMPTY, category_id: String(categories[0]?.id ?? '') }
      : fromArticle(article),
  );
  const [form, setForm] = useState(initial);
  const [baseline, setBaseline] = useState(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  // Dopo la creazione si arriva qui con state.saved: la conferma va mostrata sul form nuovo.
  const location = useLocation();
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(() =>
    (location.state as { saved?: boolean } | null)?.saved === true
      ? { kind: 'ok', text: 'Articolo salvato.' }
      : null,
  );
  const [saving, setSaving] = useState(false);
  const formRef = useRef<HTMLFormElement>(null);
  const dirty = hasChanges(form, baseline);
  const release = useUnsaved(dirty);
  useSaveShortcut(formRef);

  const draftId = article === null ? 'nuovo' : String(article.id);
  const [draft, setDraft] = useState(() => {
    const found = readDraft<FormState>(draftId);
    return found !== null && hasChanges({ ...initial, ...found.form }, initial) ? found : null;
  });
  // Finché la proposta di ripristino è aperta la bozza salvata non si tocca.
  useEffect(() => {
    if (draft !== null) return;
    if (!dirty) {
      removeDraft(draftId);
      return;
    }
    const write = () => {
      writeDraft(draftId, form);
    };
    const timer = setTimeout(write, 500);
    window.addEventListener('pagehide', write);
    return () => {
      clearTimeout(timer);
      window.removeEventListener('pagehide', write);
    };
  }, [draft, dirty, draftId, form]);
  const set =
    <K extends keyof FormState>(key: K) =>
    (value: FormState[K]) => {
      setForm((f) => ({ ...f, [key]: value }));
    };

  const save = async (event: SubmitEvent) => {
    event.preventDefault();
    if (saving) return;
    setSaving(true);
    setNotice(null);
    const { intro, body } = splitReadMore(form.html);
    const payload = {
      title: form.title,
      slug: form.slug,
      category_id: Number(form.category_id),
      intro_html: intro,
      body_html: body,
      status: form.status,
      is_featured: form.is_featured,
      access: form.access,
      published_at: form.published_at === '' ? null : new Date(form.published_at).toISOString(),
      meta_description: form.meta_description,
      tags: form.tags.map((t) => t.ref),
      sidebar: form.sidebar,
    };
    try {
      const saved =
        article === null
          ? await sendJson<Article>('POST', '/api/admin/articles', payload)
          : await sendJson<Article>('PUT', `/api/admin/articles/${String(article.id)}`, payload);
      setErrors({});
      removeDraft(draftId);
      setDraft(null);
      await client.invalidateQueries({ queryKey: ['articles'] });
      await client.invalidateQueries({ queryKey: ['article', saved.id] });
      if (article === null) {
        release();
        setBaseline(form);
        removeDraft(draftId);
        void navigate(`/admin/articoli/${String(saved.id)}`, {
          replace: true,
          state: { saved: true },
        });
      } else {
        setForm(fromArticle(saved));
        setBaseline(fromArticle(saved));
        setNotice({ kind: 'ok', text: 'Articolo salvato.' });
      }
    } catch (error) {
      setErrors(fieldErrors(error));
      setNotice({ kind: 'error', text: errorMessage(error) });
    } finally {
      setSaving(false);
    }
  };

  return (
    <form
      ref={formRef}
      className={styles.form}
      onSubmit={(e) => void save(e)}
      aria-label="Articolo"
    >
      {draft !== null && (
        <div className={cx(styles.notice, styles.noticeOk, styles.draft)} role="status">
          <span>
            C'è una bozza non salvata di questo articolo ({formatDateTime(draft.savedAt)}).
          </span>
          <Button
            onClick={() => {
              setForm({ ...initial, ...draft.form });
              setDraft(null);
            }}
          >
            Ripristina la bozza
          </Button>
          <Button
            onClick={() => {
              removeDraft(draftId);
              setDraft(null);
            }}
          >
            Scarta
          </Button>
        </div>
      )}
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <TextInput
        label="Titolo"
        required
        maxLength={255}
        value={form.title}
        onChange={set('title')}
        error={errors.title}
      />
      <div className={styles.grid2}>
        <TextInput
          label="Slug"
          value={form.slug}
          onChange={set('slug')}
          error={errors.slug}
          hint="Vuoto = generato dal titolo."
          pattern="[a-z0-9]+(-[a-z0-9]+)*"
        />
        <Select
          label="Categoria"
          value={form.category_id}
          onChange={set('category_id')}
          error={errors.category_id}
          options={categories.map((c) => ({
            value: String(c.id),
            label: `${'— '.repeat(c.path.split('/').length - 1)}${c.title}`,
          }))}
        />
      </div>
      <RichEditor
        label="Testo"
        value={form.html}
        onChange={set('html')}
        readMore
        iframeHosts={iframeHosts}
      />
      <p className={styles.hint}>
        Il separatore «Leggi tutto» divide l'introduzione (mostrata negli elenchi) dal resto del
        testo.
      </p>
      {(errors.intro_html !== undefined || errors.body_html !== undefined) && (
        <span className={styles.fieldError}>{errors.intro_html ?? errors.body_html}</span>
      )}
      <TagPicker value={form.tags} onChange={set('tags')} error={errors.tags} />
      <div className={styles.grid2}>
        <Select
          label="Stato"
          value={form.status}
          onChange={set('status')}
          options={[
            { value: 'draft', label: 'Bozza' },
            { value: 'published', label: 'Pubblicato' },
          ]}
        />
        <Select
          label="Accesso"
          value={form.access}
          onChange={set('access')}
          options={[
            { value: 'public', label: 'Pubblico' },
            { value: 'registered', label: 'Solo utenti registrati' },
          ]}
        />
        <TextInput
          label="Data di pubblicazione"
          type="datetime-local"
          value={form.published_at}
          onChange={set('published_at')}
          error={errors.published_at}
          hint="Vuota = al momento della pubblicazione. Una data futura programma l'articolo."
        />
      </div>
      <Checkbox
        label="In evidenza (in cima al blog della categoria)"
        checked={form.is_featured}
        onChange={set('is_featured')}
      />
      <TextArea
        label="Meta description"
        value={form.meta_description}
        onChange={set('meta_description')}
        rows={2}
        error={errors.meta_description}
      />
      <SidebarEditor
        value={form.sidebar}
        onChange={set('sidebar')}
        errors={errors}
        visitSubject={article === null ? null : `article:${String(article.id)}`}
        visitHits={article?.hits}
      />
      <div className={cx(styles.actions, styles.formActions)} ref={trackActionsHeight}>
        <Button type="submit" variant="primary" disabled={saving}>
          {saving ? 'Salvataggio…' : 'Salva'}
        </Button>
        {article !== null && (
          <a className={styles.button} href={withBase(article.url)} target="_blank" rel="noopener">
            Vedi sul sito
          </a>
        )}
        <Link to="/admin/articoli">Torna all'elenco</Link>
      </div>
    </form>
  );
}

/** Creazione e modifica di un articolo (A4, A5). */
export function ArticleEditPage() {
  const { id } = useParams();
  const article = useApi<Article>(
    ['article', Number(id)],
    id === undefined ? null : `/api/admin/articles/${id}`,
  );
  const categories = useApi<{ data: Category[] }>(['categories'], '/api/admin/categories');
  const settings = useApi<Schemas['Settings']>(['settings'], '/api/admin/settings');

  const loading = (id !== undefined && article.isPending) || categories.isPending;
  return (
    <>
      <PageHeader title={id === undefined ? 'Nuovo articolo' : 'Modifica articolo'} />
      {article.isError && <Notice kind="error">{errorMessage(article.error)}</Notice>}
      {loading && <p role="status">Caricamento…</p>}
      {!loading && categories.data !== undefined && categories.data.data.length === 0 && (
        <Notice kind="error">
          Prima di scrivere un articolo crea almeno una <Link to="/admin/categorie">categoria</Link>
          .
        </Notice>
      )}
      {!loading &&
        categories.data !== undefined &&
        categories.data.data.length > 0 &&
        (id === undefined || article.data !== undefined) && (
          <ArticleForm
            key={id ?? 'nuovo'}
            article={id === undefined ? null : (article.data ?? null)}
            categories={categories.data.data}
            iframeHosts={settings.data?.['content.iframe_hosts'] ?? []}
          />
        )}
    </>
  );
}
