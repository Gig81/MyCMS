import { useState, type SubmitEvent } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import { RichEditor } from '../components/RichEditor';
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
} from '../ui';

type Block = Schemas['Block'];
type BlockType = Schemas['BlockType'];

const TYPE_LABELS: Record<BlockType, string> = {
  html: 'Testo HTML',
  latest_articles: 'Ultimi articoli',
  login: 'Accesso',
  social_links: 'Profili social',
};

interface Draft {
  id: number | null;
  title: string;
  show_title: boolean;
  type: BlockType;
  position: Schemas['BlockPosition'];
  content_html: string;
  is_published: boolean;
  ordering: string;
  count: string;
  category_ids: number[];
}

function BlockForm({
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
  const categories = useApi<{ data: Schemas['AdminCategory'][] }>(
    ['categories'],
    '/api/admin/categories',
  );
  const save = useAction(
    (payload: Record<string, unknown>) =>
      form.id === null
        ? sendJson('POST', '/api/admin/blocks', payload)
        : sendJson('PUT', `/api/admin/blocks/${String(form.id)}`, payload),
    ['blocks'],
  );
  const submit = (event: SubmitEvent) => {
    event.preventDefault();
    save.mutate(
      {
        title: form.title,
        show_title: form.show_title,
        type: form.type,
        position: form.position,
        content_html: form.content_html,
        is_published: form.is_published,
        ordering: form.ordering === '' ? null : Number(form.ordering),
        config:
          form.type === 'latest_articles'
            ? { count: Number(form.count), category_ids: form.category_ids }
            : {},
      },
      {
        onSuccess: () => {
          onSaved(`Blocco «${form.title}» salvato.`);
        },
        onError: (e) => {
          setErrors(fieldErrors(e));
          setError(errorMessage(e));
        },
      },
    );
  };
  return (
    <Modal title={form.id === null ? 'Nuovo blocco' : 'Modifica blocco'} onClose={onClose} wide>
      <form className={styles.form} onSubmit={submit} aria-label="Blocco">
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
              setForm({ ...form, type });
            }}
            options={Object.entries(TYPE_LABELS).map(([value, label]) => ({
              value: value as BlockType,
              label,
            }))}
          />
          <Select
            label="Posizione"
            value={form.position}
            onChange={(position) => {
              setForm({ ...form, position });
            }}
            options={[
              { value: 'sidebar', label: 'Barra laterale' },
              { value: 'footer', label: 'Footer' },
            ]}
          />
          <TextInput
            label="Ordine"
            type="number"
            min={0}
            value={form.ordering}
            onChange={(ordering) => {
              setForm({ ...form, ordering });
            }}
            hint="Vuoto = in fondo."
          />
        </div>
        <Checkbox
          label="Mostra il titolo"
          checked={form.show_title}
          onChange={(show_title) => {
            setForm({ ...form, show_title });
          }}
        />
        <Checkbox
          label="Pubblicato"
          checked={form.is_published}
          onChange={(is_published) => {
            setForm({ ...form, is_published });
          }}
        />
        {form.type === 'html' && (
          <RichEditor
            label="Contenuto"
            value={form.content_html}
            onChange={(content_html) => {
              setForm({ ...form, content_html });
            }}
          />
        )}
        {form.type === 'latest_articles' && (
          <>
            <TextInput
              label="Numero di articoli"
              type="number"
              min={1}
              max={20}
              value={form.count}
              onChange={(count) => {
                setForm({ ...form, count });
              }}
              error={errors['config.count']}
            />
            <fieldset className={styles.card}>
              <legend>Categorie (nessuna = tutte)</legend>
              {categories.data?.data.map((c) => (
                <Checkbox
                  key={c.id}
                  label={`${'— '.repeat(c.path.split('/').length - 1)}${c.title}`}
                  checked={form.category_ids.includes(c.id)}
                  onChange={(checked) => {
                    setForm({
                      ...form,
                      category_ids: checked
                        ? [...form.category_ids, c.id]
                        : form.category_ids.filter((id) => id !== c.id),
                    });
                  }}
                />
              ))}
            </fieldset>
          </>
        )}
        <Button type="submit" variant="primary" disabled={save.isPending}>
          Salva
        </Button>
      </form>
    </Modal>
  );
}

/** Blocchi laterali e del footer (A11). */
export function BlocksPage() {
  const list = useApi<{ data: Block[] }>(['blocks'], '/api/admin/blocks');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const remove = useAction(
    (id: number) => sendJson('DELETE', `/api/admin/blocks/${String(id)}`),
    ['blocks'],
  );
  const edit = (b: Block | null) => {
    setDraft(
      b === null
        ? {
            id: null,
            title: '',
            show_title: true,
            type: 'html',
            position: 'sidebar',
            content_html: '',
            is_published: true,
            ordering: '',
            count: '5',
            category_ids: [],
          }
        : {
            id: b.id,
            title: b.title,
            show_title: b.show_title,
            type: b.type,
            position: b.position,
            content_html: b.content_html,
            is_published: b.is_published,
            ordering: String(b.ordering),
            count: String(b.config.count ?? 5),
            category_ids: b.config.category_ids ?? [],
          },
    );
  };
  return (
    <>
      <PageHeader
        title="Blocchi"
        actions={
          <Button
            variant="primary"
            onClick={() => {
              edit(null);
            }}
          >
            Nuovo blocco
          </Button>
        }
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      {(['sidebar', 'footer'] as const).map((position) => (
        <section key={position}>
          <h2>{position === 'sidebar' ? 'Barra laterale' : 'Footer'}</h2>
          <table className={styles.table}>
            <thead>
              <tr>
                <th scope="col">Ordine</th>
                <th scope="col">Titolo</th>
                <th scope="col">Tipo</th>
                <th scope="col">Stato</th>
                <th scope="col">Azioni</th>
              </tr>
            </thead>
            <tbody>
              {list.data?.data
                .filter((b) => b.position === position)
                .map((b) => (
                  <tr key={b.id}>
                    <td>{b.ordering}</td>
                    <td>{b.title}</td>
                    <td>{TYPE_LABELS[b.type]}</td>
                    <td>{b.is_published ? 'Pubblicato' : 'Non pubblicato'}</td>
                    <td>
                      <div className={styles.row}>
                        <Button
                          onClick={() => {
                            edit(b);
                          }}
                        >
                          Modifica
                        </Button>
                        <ConfirmButton
                          label="Elimina"
                          question={`Eliminare il blocco «${b.title}»?`}
                          onConfirm={() => {
                            remove.mutate(b.id, {
                              onSuccess: () => {
                                setNotice({ kind: 'ok', text: `Blocco «${b.title}» eliminato.` });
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
        </section>
      ))}
      {draft !== null && (
        <BlockForm
          draft={draft}
          onClose={() => {
            setDraft(null);
          }}
          onSaved={(text) => {
            setDraft(null);
            setNotice({ kind: 'ok', text });
          }}
        />
      )}
    </>
  );
}
