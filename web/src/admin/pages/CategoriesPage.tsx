import { useRef, useState, type SubmitEvent } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';
import styles from '../admin.module.css';
import { RichEditor } from '../components/RichEditor';
import { TreeEditor, useTreeKey, type TreeItem } from '../components/TreeEditor';
import { Checkbox, Select, TextArea, TextInput } from '../fields';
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
} from '../ui';
import { hasChanges, useSaveShortcut, useUnsaved } from '../unsaved';

type Category = Schemas['AdminCategory'];

interface Draft {
  id: number | null;
  title: string;
  slug: string;
  parent_id: string;
  description_html: string;
  access: Schemas['Access'];
  is_published: boolean;
  meta_description: string;
}

function CategoryForm({
  draft,
  categories,
  onClose,
  onSaved,
}: {
  draft: Draft;
  categories: Category[];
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
        ? sendJson('POST', '/api/admin/categories', payload)
        : sendJson('PUT', `/api/admin/categories/${String(form.id)}`, payload),
    ['categories'],
  );
  const submit = (event: SubmitEvent) => {
    event.preventDefault();
    save.mutate(
      {
        title: form.title,
        slug: form.slug,
        parent_id: form.parent_id === '' ? null : Number(form.parent_id),
        description_html: form.description_html,
        access: form.access,
        is_published: form.is_published,
        meta_description: form.meta_description,
      },
      {
        onSuccess: () => {
          onSaved(`Categoria «${form.title}» salvata.`);
        },
        onError: (e) => {
          setErrors(fieldErrors(e));
          setError(errorMessage(e));
        },
      },
    );
  };
  // Una categoria non può stare dentro se stessa o un suo discendente.
  const own = categories.find((c) => c.id === form.id);
  const parents = categories.filter(
    (c) => own === undefined || (c.id !== own.id && !c.path.startsWith(`${own.path}/`)),
  );
  return (
    <Modal
      title={form.id === null ? 'Nuova categoria' : 'Modifica categoria'}
      onClose={onClose}
      wide
      dirty={dirty}
    >
      <form ref={formRef} className={styles.form} onSubmit={submit} aria-label="Categoria">
        {error !== null && <Notice kind="error">{error}</Notice>}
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
          <Select
            label="Categoria genitore"
            value={form.parent_id}
            onChange={(parent_id) => {
              setForm({ ...form, parent_id });
            }}
            error={errors.parent_id}
            options={[
              { value: '', label: '— Nessuna (primo livello)' },
              ...parents.map((c) => ({
                value: String(c.id),
                label: `${'— '.repeat(c.path.split('/').length - 1)}${c.title}`,
              })),
            ]}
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
          label="Pubblicata"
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
        <TextArea
          label="Meta description"
          rows={2}
          value={form.meta_description}
          onChange={(meta_description) => {
            setForm({ ...form, meta_description });
          }}
          error={errors.meta_description}
        />
        <Button type="submit" variant="primary" disabled={save.isPending}>
          Salva
        </Button>
      </form>
    </Modal>
  );
}

/** Categorie ad albero (A6): creazione, modifica, riordino, spostamento, eliminazione. */
export function CategoriesPage() {
  const list = useApi<{ data: Category[] }>(['categories'], '/api/admin/categories');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const [treeKey, resetTree] = useTreeKey();
  const saveTree = useAction(
    (items: TreeItem[]) => sendJson('PUT', '/api/admin/categories/tree', { items }),
    ['categories'],
  );
  const remove = useAction(
    (id: number) => sendJson('DELETE', `/api/admin/categories/${String(id)}`),
    ['categories'],
  );
  const categories = list.data?.data ?? [];

  const edit = (c: Category | null, parentId: number | null = null) => {
    setDraft(
      c === null
        ? {
            id: null,
            title: '',
            slug: '',
            parent_id: parentId === null ? '' : String(parentId),
            description_html: '',
            access: 'public',
            is_published: true,
            meta_description: '',
          }
        : {
            id: c.id,
            title: c.title,
            slug: c.slug,
            parent_id: c.parent_id === null ? '' : String(c.parent_id),
            description_html: c.description_html,
            access: c.access,
            is_published: c.is_published,
            meta_description: c.meta_description,
          },
    );
  };

  return (
    <>
      <PageHeader
        title="Categorie"
        actions={
          <Button
            variant="primary"
            onClick={() => {
              edit(null);
            }}
          >
            Nuova categoria
          </Button>
        }
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      {list.data !== undefined && categories.length === 0 && <p>Nessuna categoria.</p>}
      {categories.length > 0 && (
        <TreeEditor
          key={treeKey}
          nodes={categories}
          saving={saveTree.isPending}
          label={(c) => (
            <>
              <strong>{c.title}</strong> <span className={styles.muted}>/{c.path}</span>
              {!c.is_published && <span className={styles.muted}> · non pubblicata</span>}
              {c.access === 'registered' && <span className={styles.muted}> · riservata</span>}
            </>
          )}
          actions={(c) => (
            <>
              <Button
                onClick={() => {
                  edit(c);
                }}
              >
                Modifica
              </Button>
              <Button
                onClick={() => {
                  edit(null, c.id);
                }}
              >
                + Sottocategoria
              </Button>
              <a className={styles.button} href={withBase(c.url)} target="_blank" rel="noopener">
                Vedi
              </a>
              <ConfirmButton
                label="Elimina"
                question={`Eliminare la categoria «${c.title}»?`}
                onConfirm={() => {
                  remove.mutate(c.id, {
                    onSuccess: () => {
                      setNotice({ kind: 'ok', text: `Categoria «${c.title}» eliminata.` });
                    },
                    onError: (e) => {
                      setNotice({ kind: 'error', text: errorMessage(e) });
                    },
                  });
                }}
              />
            </>
          )}
          onSave={(items) => {
            saveTree.mutate(items, {
              onSuccess: () => {
                resetTree();
                setNotice({ kind: 'ok', text: 'Ordine delle categorie salvato.' });
              },
              onError: (e) => {
                setNotice({ kind: 'error', text: errorMessage(e) });
              },
            });
          }}
        />
      )}
      {draft !== null && (
        <CategoryForm
          draft={draft}
          categories={categories}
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
