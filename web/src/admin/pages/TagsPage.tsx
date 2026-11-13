import { useState } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import { TextInput } from '../fields';
import {
  Button,
  ConfirmButton,
  Modal,
  Notice,
  PageHeader,
  Pager,
  errorMessage,
  useAction,
  useApi,
  useDebounced,
} from '../ui';

type Tag = Schemas['AdminTag'];

function TagForm({
  tag,
  onClose,
  onSaved,
}: {
  tag: Tag | null;
  onClose: () => void;
  onSaved: (text: string) => void;
}) {
  const [title, setTitle] = useState(tag?.title ?? '');
  const [slug, setSlug] = useState(tag?.slug ?? '');
  const [error, setError] = useState<string | null>(null);
  const save = useAction(
    () =>
      tag === null
        ? sendJson('POST', '/api/admin/tags', { title, slug })
        : sendJson('PUT', `/api/admin/tags/${String(tag.id)}`, { title, slug }),
    ['tags'],
  );
  return (
    <Modal title={tag === null ? 'Nuovo tag' : 'Modifica tag'} onClose={onClose}>
      <form
        className={styles.form}
        aria-label="Tag"
        onSubmit={(e) => {
          e.preventDefault();
          save.mutate(undefined, {
            onSuccess: () => {
              onSaved(`Tag «${title}» salvato.`);
            },
            onError: (err) => {
              setError(errorMessage(err));
            },
          });
        }}
      >
        {error !== null && <Notice kind="error">{error}</Notice>}
        <TextInput label="Titolo" required value={title} onChange={setTitle} />
        <TextInput
          label="Slug"
          value={slug}
          onChange={setSlug}
          hint="Vuoto = generato dal titolo."
        />
        <Button type="submit" variant="primary">
          Salva
        </Button>
      </form>
    </Modal>
  );
}

function MergeForm({
  source,
  onClose,
  onDone,
}: {
  source: Tag;
  onClose: () => void;
  onDone: (text: string) => void;
}) {
  const [target, setTarget] = useState('');
  const [error, setError] = useState<string | null>(null);
  const all = useApi<{ data: Tag[] }>(['tags', 'all'], '/api/admin/tags?per_page=100');
  const merge = useAction(
    () =>
      sendJson('POST', `/api/admin/tags/${String(source.id)}/merge`, { target_id: Number(target) }),
    ['tags', 'articles'],
  );
  return (
    <Modal title={`Unisci «${source.title}»`} onClose={onClose}>
      <form
        className={styles.form}
        aria-label="Unione dei tag"
        onSubmit={(e) => {
          e.preventDefault();
          merge.mutate(undefined, {
            onSuccess: () => {
              onDone(`«${source.title}» unito.`);
            },
            onError: (err) => {
              setError(errorMessage(err));
            },
          });
        }}
      >
        {error !== null && <Notice kind="error">{error}</Notice>}
        <p>
          Gli articoli con «{source.title}» passano al tag scelto; «{source.title}» viene eliminato.
        </p>
        <label className={styles.field}>
          <span>Tag di destinazione</span>
          <select
            className={styles.select}
            required
            value={target}
            onChange={(e) => {
              setTarget(e.target.value);
            }}
          >
            <option value="">— Scegli</option>
            {all.data?.data
              .filter((t) => t.id !== source.id)
              .map((t) => (
                <option key={t.id} value={t.id}>
                  {t.title}
                </option>
              ))}
          </select>
        </label>
        <Button type="submit" variant="primary" disabled={target === ''}>
          Unisci
        </Button>
      </form>
    </Modal>
  );
}

/** Tag (A7): elenco con numero di articoli, CRUD e unione. */
export function TagsPage() {
  const [q, setQ] = useState('');
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<Tag | null | 'new'>(null);
  const [merging, setMerging] = useState<Tag | null>(null);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const query = useDebounced(q);
  const list = useApi<{ data: Tag[]; meta: Schemas['PageMeta'] }>(
    ['tags', query, page],
    `/api/admin/tags?page=${String(page)}&q=${encodeURIComponent(query)}`,
  );
  const remove = useAction(
    (id: number) => sendJson('DELETE', `/api/admin/tags/${String(id)}`),
    ['tags'],
  );
  const done = (text: string) => {
    setEditing(null);
    setMerging(null);
    setNotice({ kind: 'ok', text });
  };

  return (
    <>
      <PageHeader
        title="Tag"
        actions={
          <Button
            variant="primary"
            onClick={() => {
              setEditing('new');
            }}
          >
            Nuovo tag
          </Button>
        }
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <div className={styles.toolbar}>
        <input
          className={styles.input}
          style={{ maxWidth: '20rem' }}
          type="search"
          aria-label="Cerca tag"
          placeholder="Cerca"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
        />
      </div>
      {list.data !== undefined && (
        <>
          <table className={styles.table}>
            <thead>
              <tr>
                <th scope="col">Tag</th>
                <th scope="col">Slug</th>
                <th scope="col">Articoli</th>
                <th scope="col">Azioni</th>
              </tr>
            </thead>
            <tbody>
              {list.data.data.map((tag) => (
                <tr key={tag.id}>
                  <td>{tag.title}</td>
                  <td>{tag.slug}</td>
                  <td>{tag.article_count}</td>
                  <td>
                    <div className={styles.row}>
                      <Button
                        onClick={() => {
                          setEditing(tag);
                        }}
                      >
                        Modifica
                      </Button>
                      <Button
                        onClick={() => {
                          setMerging(tag);
                        }}
                      >
                        Unisci…
                      </Button>
                      <ConfirmButton
                        label="Elimina"
                        question={`Eliminare il tag «${tag.title}»?`}
                        onConfirm={() => {
                          remove.mutate(tag.id, {
                            onSuccess: () => {
                              done(`Tag «${tag.title}» eliminato.`);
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
          <Pager
            page={page}
            perPage={list.data.meta.per_page}
            total={list.data.meta.total}
            onChange={setPage}
          />
        </>
      )}
      {editing !== null && (
        <TagForm
          tag={editing === 'new' ? null : editing}
          onClose={() => {
            setEditing(null);
          }}
          onSaved={done}
        />
      )}
      {merging !== null && (
        <MergeForm
          source={merging}
          onClose={() => {
            setMerging(null);
          }}
          onDone={done}
        />
      )}
    </>
  );
}
