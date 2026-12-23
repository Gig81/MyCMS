import { useRef, useState, type SubmitEvent } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import {
  BLOCK_TYPE_LABELS,
  BlockContentFields,
  defaultConfig,
  type BlockConfig,
} from '../components/BlockFields';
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
import { hasChanges, useSaveShortcut, useUnsaved } from '../unsaved';

type Block = Schemas['Block'];
type BlockType = Schemas['BlockType'];

const TYPE_LABELS = BLOCK_TYPE_LABELS;

interface Draft {
  id: number | null;
  title: string;
  show_title: boolean;
  type: BlockType;
  position: Schemas['BlockPosition'];
  content_html: string;
  is_published: boolean;
  ordering: string;
  config: BlockConfig;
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
  const formRef = useRef<HTMLFormElement>(null);
  const dirty = hasChanges(form, draft);
  useUnsaved(dirty);
  useSaveShortcut(formRef);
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
        config: form.config,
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
    <Modal
      title={form.id === null ? 'Nuovo blocco' : 'Modifica blocco'}
      onClose={onClose}
      wide
      dirty={dirty}
    >
      <form ref={formRef} className={styles.form} onSubmit={submit} aria-label="Blocco">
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
              setForm({ ...form, type, config: defaultConfig(type) });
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
        <BlockContentFields
          value={{ type: form.type, config: form.config, content_html: form.content_html }}
          onChange={(content) => {
            setForm({ ...form, ...content });
          }}
          errors={errors}
        />
        <Button type="submit" variant="primary" disabled={save.isPending}>
          Salva
        </Button>
      </form>
    </Modal>
  );
}

/** Blocchi laterali e del footer (A11, A18). */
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
            config: defaultConfig('html'),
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
            config: { ...defaultConfig(b.type), ...b.config },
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
