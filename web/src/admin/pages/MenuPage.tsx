import { useRef, useState, type SubmitEvent } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';
import styles from '../admin.module.css';
import { DEFAULT_SIDEBAR, SidebarEditor, type SidebarValue } from '../components/SidebarEditor';
import { TreeEditor, useTreeKey, type TreeItem } from '../components/TreeEditor';
import { Checkbox, Select, TextInput } from '../fields';
import {
  Button,
  ConfirmButton,
  Modal,
  Notice,
  PageHeader,
  errorMessage,
  fieldErrors,
  useAction,
  useApi,
  useDebounced,
} from '../ui';
import { hasChanges, useSaveShortcut, useUnsaved } from '../unsaved';

type MenuItem = Schemas['MenuItem'];
type MenuType = Schemas['MenuItemType'];

const TYPES: { value: MenuType; label: string }[] = [
  { value: 'home', label: 'Home' },
  { value: 'article', label: 'Articolo' },
  { value: 'category_blog', label: 'Categoria (blog)' },
  { value: 'category_list', label: 'Categoria (elenco)' },
  { value: 'album_index', label: 'Indice degli album' },
  { value: 'album', label: 'Album' },
  { value: 'tag', label: 'Tag' },
  { value: 'contact', label: 'Contatti' },
  { value: 'external_url', label: 'Link esterno' },
];

interface Draft {
  id: number | null;
  title: string;
  slug: string;
  parent_id: number | null;
  type: MenuType;
  target_id: string;
  external_url: string;
  is_published: boolean;
  access: Schemas['Access'];
  show_in_nav: boolean;
  sidebar: SidebarValue;
  visit_subject: string | null;
}

/** Selettore della destinazione secondo il tipo di voce (A8). */
function TargetSelector({
  type,
  value,
  onChange,
  error,
}: {
  type: MenuType;
  value: string;
  onChange: (v: string) => void;
  error?: string | undefined;
}) {
  const [q, setQ] = useState('');
  const query = useDebounced(q);
  const categories = useApi<{ data: Schemas['AdminCategory'][] }>(
    ['categories'],
    type === 'category_blog' || type === 'category_list' ? '/api/admin/categories' : null,
  );
  const albums = useApi<{ data: Schemas['AdminAlbum'][] }>(
    ['albums'],
    type === 'album' ? '/api/admin/albums' : null,
  );
  const tags = useApi<{ data: Schemas['AdminTag'][] }>(
    ['tags', 'all'],
    type === 'tag' ? '/api/admin/tags?per_page=100' : null,
  );
  const articles = useApi<{ data: Schemas['AdminArticleSummary'][] }>(
    ['articles', 'pick', query, value],
    type === 'article' || type === 'home'
      ? `/api/admin/articles?per_page=50&status=published&sort=title${query === '' ? '' : `&q=${encodeURIComponent(query)}`}`
      : null,
  );

  if (type === 'category_blog' || type === 'category_list') {
    return (
      <Select
        label="Categoria"
        value={value}
        onChange={onChange}
        error={error}
        options={[
          { value: '', label: '— Scegli' },
          ...(categories.data?.data ?? []).map((c) => ({
            value: String(c.id),
            label: `${'— '.repeat(c.path.split('/').length - 1)}${c.title}`,
          })),
        ]}
      />
    );
  }
  if (type === 'album') {
    return (
      <Select
        label="Album"
        value={value}
        onChange={onChange}
        error={error}
        options={[
          { value: '', label: '— Scegli' },
          ...(albums.data?.data ?? []).map((a) => ({ value: String(a.id), label: a.title })),
        ]}
      />
    );
  }
  if (type === 'tag') {
    return (
      <Select
        label="Tag"
        value={value}
        onChange={onChange}
        error={error}
        options={[
          { value: '', label: '— Scegli' },
          ...(tags.data?.data ?? []).map((t) => ({ value: String(t.id), label: t.title })),
        ]}
      />
    );
  }
  if (type === 'article' || type === 'home') {
    return (
      <div className={styles.grid2}>
        <TextInput label="Cerca l'articolo" type="search" value={q} onChange={setQ} />
        <Select
          label={type === 'home' ? 'Articolo mostrato in home (facoltativo)' : 'Articolo'}
          value={value}
          onChange={onChange}
          error={error}
          options={[
            { value: '', label: type === 'home' ? '— Nessuno' : '— Scegli' },
            ...(articles.data?.data ?? []).map((a) => ({ value: String(a.id), label: a.title })),
          ]}
        />
      </div>
    );
  }
  return null;
}

function MenuForm({
  draft,
  onClose,
  onSaved,
}: {
  draft: Draft;
  onClose: () => void;
  onSaved: (text: string) => void;
}) {
  const [form, setForm] = useState(draft);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const formRef = useRef<HTMLFormElement>(null);
  const dirty = hasChanges(form, draft);
  useUnsaved(dirty);
  useSaveShortcut(formRef);
  const save = useAction(
    (payload: Record<string, unknown>) =>
      form.id === null
        ? sendJson('POST', '/api/admin/menu-items', payload)
        : sendJson('PUT', `/api/admin/menu-items/${String(form.id)}`, payload),
    ['menu-items'],
  );
  const submit = (event: SubmitEvent) => {
    event.preventDefault();
    save.mutate(
      {
        title: form.title,
        slug: form.slug,
        parent_id: form.parent_id,
        type: form.type,
        target_id: form.target_id === '' ? null : Number(form.target_id),
        external_url: form.external_url,
        is_published: form.is_published,
        access: form.access,
        show_in_nav: form.show_in_nav,
        ...(form.type === 'external_url' ? {} : { sidebar: form.sidebar }),
      },
      {
        onSuccess: () => {
          onSaved(`Voce «${form.title}» salvata.`);
        },
        onError: (e) => {
          setErrors(fieldErrors(e));
          setError(errorMessage(e));
        },
      },
    );
  };
  const hasPath = form.type !== 'home' && form.type !== 'external_url';
  return (
    <Modal
      title={form.id === null ? 'Nuova voce di menu' : 'Modifica voce di menu'}
      onClose={onClose}
      wide
      dirty={dirty}
    >
      <form ref={formRef} className={styles.form} onSubmit={submit} aria-label="Voce di menu">
        {error !== null && <Notice kind="error">{error}</Notice>}
        <div className={styles.grid2}>
          <TextInput
            label="Titolo"
            required
            value={form.title}
            onChange={(title) => {
              setForm({ ...form, title });
            }}
            error={errors.title}
          />
          <Select
            label="Tipo"
            value={form.type}
            onChange={(type) => {
              setForm({ ...form, type, target_id: '' });
            }}
            options={TYPES}
            error={errors.type}
          />
        </div>
        <TargetSelector
          type={form.type}
          value={form.target_id}
          onChange={(target_id) => {
            setForm({ ...form, target_id });
          }}
          error={errors.target_id}
        />
        {form.type === 'external_url' && (
          <TextInput
            label="Indirizzo"
            type="url"
            placeholder="https://"
            value={form.external_url}
            onChange={(external_url) => {
              setForm({ ...form, external_url });
            }}
            error={errors.external_url ?? errors.url}
          />
        )}
        {hasPath && (
          <TextInput
            label="Slug"
            value={form.slug}
            onChange={(slug) => {
              setForm({ ...form, slug });
            }}
            error={errors.slug}
            hint="Ultima parte dell'indirizzo; vuoto = generato dal titolo."
          />
        )}
        <div className={styles.grid2}>
          <Select
            label="Accesso"
            value={form.access}
            onChange={(access) => {
              setForm({ ...form, access });
            }}
            options={[
              { value: 'public', label: 'Tutti' },
              { value: 'registered', label: 'Solo utenti registrati' },
            ]}
          />
        </div>
        <Checkbox
          label="Pubblicata"
          checked={form.is_published}
          onChange={(is_published) => {
            setForm({ ...form, is_published });
          }}
        />
        <Checkbox
          label="Mostra nel menu (altrimenti la pagina esiste ma non compare nella navigazione)"
          checked={form.show_in_nav}
          onChange={(show_in_nav) => {
            setForm({ ...form, show_in_nav });
          }}
        />
        {form.type !== 'external_url' && (
          <SidebarEditor
            value={form.sidebar}
            onChange={(sidebar) => {
              setForm({ ...form, sidebar });
            }}
            errors={errors}
            visitSubject={form.id === null ? null : form.visit_subject}
          />
        )}
        {errors.parent_id !== undefined && <Notice kind="error">{errors.parent_id}</Notice>}
        <Button type="submit" variant="primary" disabled={save.isPending}>
          Salva
        </Button>
      </form>
    </Modal>
  );
}

/** Menu ad albero (A8): trascinamento, tipi di voce con destinazione, path generato dagli slug. */
export function MenuPage() {
  const list = useApi<{ data: MenuItem[] }>(['menu-items'], '/api/admin/menu-items');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const [treeKey, resetTree] = useTreeKey();
  const saveTree = useAction(
    (items: TreeItem[]) => sendJson('PUT', '/api/admin/menu-items/tree', { items }),
    ['menu-items'],
  );
  const remove = useAction(
    (id: number) => sendJson('DELETE', `/api/admin/menu-items/${String(id)}`),
    ['menu-items'],
  );
  const items = list.data?.data ?? [];

  const edit = (item: MenuItem | null, parentId: number | null = null) => {
    setDraft(
      item === null
        ? {
            id: null,
            title: '',
            slug: '',
            parent_id: parentId,
            type: 'category_blog',
            target_id: '',
            external_url: '',
            is_published: true,
            access: 'public',
            show_in_nav: true,
            sidebar: DEFAULT_SIDEBAR,
            visit_subject: null,
          }
        : {
            id: item.id,
            title: item.title,
            slug: item.slug,
            parent_id: item.parent_id,
            type: item.type,
            target_id: item.target_id === null ? '' : String(item.target_id),
            external_url: item.external_url ?? '',
            is_published: item.is_published,
            access: item.access,
            show_in_nav: item.show_in_nav,
            sidebar: item.sidebar,
            visit_subject: item.visit_subject,
          },
    );
  };

  return (
    <>
      <PageHeader
        title="Menu"
        actions={
          <Button
            variant="primary"
            onClick={() => {
              edit(null);
            }}
          >
            Nuova voce
          </Button>
        }
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      {list.data !== undefined && items.length === 0 && <p>Il menu è vuoto.</p>}
      {items.length > 0 && (
        <TreeEditor
          key={treeKey}
          nodes={items}
          maxDepth={3}
          saving={saveTree.isPending}
          label={(item) => (
            <>
              <strong>{item.title}</strong>{' '}
              <span className={styles.muted}>
                {TYPES.find((t) => t.value === item.type)?.label} ·{' '}
                {item.type === 'external_url' ? item.url : item.url}
              </span>
              {!item.is_published && <span className={styles.muted}> · non pubblicata</span>}
              {!item.show_in_nav && <span className={styles.muted}> · nascosta</span>}
              {item.access === 'registered' && <span className={styles.muted}> · riservata</span>}
            </>
          )}
          actions={(item) => (
            <>
              <Button
                onClick={() => {
                  edit(item);
                }}
              >
                Modifica
              </Button>
              <Button
                onClick={() => {
                  edit(null, item.id);
                }}
              >
                + Sottovoce
              </Button>
              {item.type !== 'external_url' && (
                <a
                  className={styles.button}
                  href={withBase(item.url)}
                  target="_blank"
                  rel="noopener"
                >
                  Vedi
                </a>
              )}
              <ConfirmButton
                label="Elimina"
                question={`Eliminare la voce «${item.title}»?`}
                onConfirm={() => {
                  remove.mutate(item.id, {
                    onSuccess: () => {
                      setNotice({ kind: 'ok', text: `Voce «${item.title}» eliminata.` });
                    },
                    onError: (e) => {
                      setNotice({ kind: 'error', text: errorMessage(e) });
                    },
                  });
                }}
              />
            </>
          )}
          onSave={(tree) => {
            saveTree.mutate(tree, {
              onSuccess: () => {
                resetTree();
                setNotice({ kind: 'ok', text: 'Menu salvato.' });
              },
              onError: (e) => {
                setNotice({ kind: 'error', text: errorMessage(e) });
              },
            });
          }}
        />
      )}
      {draft !== null && (
        <MenuForm
          draft={draft}
          onClose={() => {
            setDraft(null);
          }}
          onSaved={(text) => {
            setDraft(null);
            resetTree();
            setNotice({ kind: 'ok', text });
          }}
        />
      )}
    </>
  );
}
