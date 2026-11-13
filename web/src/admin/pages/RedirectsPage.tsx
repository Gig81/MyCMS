import { useState, type SubmitEvent } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import { cx } from '../../shared/cx';
import styles from '../admin.module.css';
import { Select, TextInput } from '../fields';
import {
  Button,
  ConfirmButton,
  Modal,
  Notice,
  PageHeader,
  Pager,
  errorMessage,
  fieldErrors,
  formatDateTime,
  useAction,
  useApi,
  useDebounced,
} from '../ui';

type Redirect = Schemas['Redirect'];
type NotFound = Schemas['NotFoundEntry'];

interface Draft {
  id: number | null;
  source_path: string;
  target_path: string;
  status_code: '301' | '302' | '410';
}

function RedirectForm({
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
  const save = useAction(
    (payload: Record<string, unknown>) =>
      form.id === null
        ? sendJson('POST', '/api/admin/redirects', payload)
        : sendJson('PUT', `/api/admin/redirects/${String(form.id)}`, payload),
    ['redirects', 'not-found'],
  );
  const submit = (event: SubmitEvent) => {
    event.preventDefault();
    save.mutate(
      {
        source_path: form.source_path,
        target_path: form.target_path,
        status_code: Number(form.status_code),
      },
      {
        onSuccess: () => {
          onSaved(`Redirect da ${form.source_path} salvato.`);
        },
        onError: (e) => {
          setErrors({ ...fieldErrors(e), _: errorMessage(e) });
        },
      },
    );
  };
  return (
    <Modal title={form.id === null ? 'Nuovo redirect' : 'Modifica redirect'} onClose={onClose}>
      <form className={styles.form} onSubmit={submit} aria-label="Redirect">
        {errors._ !== undefined && <Notice kind="error">{errors._}</Notice>}
        <TextInput
          label="Da (path, anche con query string)"
          required
          placeholder="/vecchio-indirizzo"
          value={form.source_path}
          onChange={(source_path) => {
            setForm({ ...form, source_path });
          }}
          error={errors.source_path}
        />
        <Select
          label="Tipo"
          value={form.status_code}
          onChange={(status_code) => {
            setForm({ ...form, status_code });
          }}
          options={[
            { value: '301', label: '301 · spostato definitivamente' },
            { value: '302', label: '302 · temporaneo' },
            { value: '410', label: '410 · rimosso' },
          ]}
        />
        {form.status_code !== '410' && (
          <TextInput
            label="A (path interno o URL https)"
            required
            placeholder="/nuovo-indirizzo"
            value={form.target_path}
            onChange={(target_path) => {
              setForm({ ...form, target_path });
            }}
            error={errors.target_path}
          />
        )}
        <Button type="submit" variant="primary" disabled={save.isPending}>
          Salva
        </Button>
      </form>
    </Modal>
  );
}

function ImportForm({ onClose, onDone }: { onClose: () => void; onDone: (text: string) => void }) {
  const [csv, setCsv] = useState('');
  const [result, setResult] = useState<Schemas['RedirectImportResult'] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const run = useAction(
    () => sendJson<Schemas['RedirectImportResult']>('POST', '/api/admin/redirects/import', { csv }),
    ['redirects', 'not-found'],
  );
  return (
    <Modal title="Importa redirect da CSV" onClose={onClose}>
      <form
        className={styles.form}
        aria-label="Importazione CSV"
        onSubmit={(e) => {
          e.preventDefault();
          run.mutate(undefined, {
            onSuccess: (r) => {
              setResult(r);
              if (r.errors.length === 0)
                onDone(
                  `Importazione completata: ${String(r.created)} nuovi, ${String(r.updated)} aggiornati.`,
                );
            },
            onError: (err) => {
              setError(errorMessage(err));
            },
          });
        }}
      >
        <p className={styles.hint}>
          Una riga per regola: sorgente,destinazione,stato (stato facoltativo, 301). L'intestazione
          è facoltativa.
        </p>
        <label className={styles.field}>
          <span>File CSV</span>
          <input
            type="file"
            accept=".csv,text/csv,text/plain"
            onChange={(e) => {
              void e.target.files?.[0]?.text().then(setCsv);
            }}
          />
        </label>
        <label className={styles.field}>
          <span>Contenuto</span>
          <textarea
            className={styles.textarea}
            rows={8}
            value={csv}
            onChange={(e) => {
              setCsv(e.target.value);
            }}
          />
        </label>
        {error !== null && <Notice kind="error">{error}</Notice>}
        {result !== null && (
          <Notice kind={result.errors.length > 0 ? 'error' : 'ok'}>
            {result.created} nuovi, {result.updated} aggiornati.
            {result.errors.map((e) => ` Riga ${String(e.line)}: ${e.message}`).join('')}
          </Notice>
        )}
        <Button type="submit" variant="primary" disabled={csv.trim() === '' || run.isPending}>
          Importa
        </Button>
      </form>
    </Modal>
  );
}

/** Redirect e registro dei 404 (A13). */
export function RedirectsPage() {
  const [tab, setTab] = useState<'redirect' | '404'>('redirect');
  const [q, setQ] = useState('');
  const [page, setPage] = useState(1);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [importing, setImporting] = useState(false);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const query = useDebounced(q);
  const redirects = useApi<{ data: Redirect[]; meta: Schemas['PageMeta'] }>(
    ['redirects', query, page],
    tab === 'redirect'
      ? `/api/admin/redirects?page=${String(page)}&q=${encodeURIComponent(query)}`
      : null,
  );
  const notFound = useApi<{ data: NotFound[]; meta: Schemas['PageMeta'] }>(
    ['not-found', query, page],
    tab === '404'
      ? `/api/admin/not-found?sort=-hits&page=${String(page)}&q=${encodeURIComponent(query)}`
      : null,
  );
  const remove = useAction(
    (id: number) => sendJson('DELETE', `/api/admin/redirects/${String(id)}`),
    ['redirects'],
  );
  const done = (text: string) => {
    setDraft(null);
    setImporting(false);
    setNotice({ kind: 'ok', text });
  };

  return (
    <>
      <PageHeader
        title="Redirect e 404"
        actions={
          <>
            <Button
              onClick={() => {
                setImporting(true);
              }}
            >
              Importa CSV
            </Button>
            <Button
              variant="primary"
              onClick={() => {
                setDraft({ id: null, source_path: '', target_path: '', status_code: '301' });
              }}
            >
              Nuovo redirect
            </Button>
          </>
        }
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <div className={styles.tabs} role="tablist">
        {(['redirect', '404'] as const).map((t) => (
          <button
            key={t}
            type="button"
            role="tab"
            aria-selected={tab === t}
            className={cx(styles.tab, tab === t && styles.tabActive)}
            onClick={() => {
              setTab(t);
              setPage(1);
            }}
          >
            {t === 'redirect' ? 'Redirect' : 'Pagine non trovate'}
          </button>
        ))}
      </div>
      <div className={styles.toolbar}>
        <input
          className={styles.input}
          style={{ maxWidth: '20rem' }}
          type="search"
          aria-label="Cerca"
          placeholder="Cerca nel path"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
        />
      </div>
      {tab === 'redirect' && redirects.data !== undefined && (
        <>
          <table className={styles.table}>
            <thead>
              <tr>
                <th scope="col">Da</th>
                <th scope="col">A</th>
                <th scope="col">Tipo</th>
                <th scope="col">Accessi</th>
                <th scope="col">Azioni</th>
              </tr>
            </thead>
            <tbody>
              {redirects.data.data.map((r) => (
                <tr key={r.id}>
                  <td>{r.source_path}</td>
                  <td>{r.status_code === 410 ? '—' : r.target_path}</td>
                  <td>{r.status_code}</td>
                  <td>
                    {r.hits}
                    {r.last_hit_at !== null && (
                      <span className={styles.muted}> · {formatDateTime(r.last_hit_at)}</span>
                    )}
                  </td>
                  <td>
                    <div className={styles.row}>
                      <Button
                        onClick={() => {
                          setDraft({
                            id: r.id,
                            source_path: r.source_path,
                            target_path: r.target_path,
                            status_code: String(r.status_code) as Draft['status_code'],
                          });
                        }}
                      >
                        Modifica
                      </Button>
                      <ConfirmButton
                        label="Elimina"
                        question={`Eliminare il redirect da ${r.source_path}?`}
                        onConfirm={() => {
                          remove.mutate(r.id, {
                            onSuccess: () => {
                              done('Redirect eliminato.');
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
            perPage={redirects.data.meta.per_page}
            total={redirects.data.meta.total}
            onChange={setPage}
          />
        </>
      )}
      {tab === '404' && notFound.data !== undefined && (
        <>
          <table className={styles.table}>
            <thead>
              <tr>
                <th scope="col">Path</th>
                <th scope="col">Accessi</th>
                <th scope="col">Ultimo</th>
                <th scope="col">Provenienza</th>
                <th scope="col">Azioni</th>
              </tr>
            </thead>
            <tbody>
              {notFound.data.data.map((n) => (
                <tr key={n.id}>
                  <td>{n.path}</td>
                  <td>{n.hits}</td>
                  <td>{formatDateTime(n.last_seen_at)}</td>
                  <td className={styles.muted}>{n.referer ?? '—'}</td>
                  <td>
                    <Button
                      onClick={() => {
                        setDraft({
                          id: null,
                          source_path: n.path,
                          target_path: '',
                          status_code: '301',
                        });
                      }}
                    >
                      Crea redirect
                    </Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <Pager
            page={page}
            perPage={notFound.data.meta.per_page}
            total={notFound.data.meta.total}
            onChange={setPage}
          />
        </>
      )}
      {draft !== null && (
        <RedirectForm
          draft={draft}
          onClose={() => {
            setDraft(null);
          }}
          onSaved={done}
        />
      )}
      {importing && (
        <ImportForm
          onClose={() => {
            setImporting(false);
          }}
          onDone={done}
        />
      )}
    </>
  );
}
