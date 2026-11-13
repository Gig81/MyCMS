import { useState } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import {
  Button,
  Notice,
  PageHeader,
  Pager,
  errorMessage,
  formatDateTime,
  useAction,
  useApi,
} from '../ui';

type Entry = Schemas['AuditEntry'];

const ENTITY_LABELS: Record<string, string> = {
  article: 'Articolo',
  category: 'Categoria',
  tag: 'Tag',
  menu_item: 'Voce di menu',
  block: 'Blocco',
  redirect: 'Redirect',
  settings: 'Impostazioni',
  user: 'Utente',
  media: 'Media',
  album: 'Album',
  contact_message: 'Messaggio',
};

/** Registro delle modifiche (A15). */
export function AuditPage() {
  const [type, setType] = useState('');
  const [page, setPage] = useState(1);
  const list = useApi<{ data: Entry[]; meta: Schemas['PageMeta'] }>(
    ['audit', type, page],
    `/api/admin/audit-log?page=${String(page)}${type === '' ? '' : `&entity_type=${type}`}`,
  );
  return (
    <>
      <PageHeader title="Registro delle modifiche" />
      <div className={styles.toolbar}>
        <select
          className={styles.select}
          style={{ maxWidth: '16rem' }}
          aria-label="Tipo di contenuto"
          value={type}
          onChange={(e) => {
            setType(e.target.value);
            setPage(1);
          }}
        >
          <option value="">Tutti i contenuti</option>
          {Object.entries(ENTITY_LABELS).map(([value, label]) => (
            <option key={value} value={value}>
              {label}
            </option>
          ))}
        </select>
      </div>
      {list.data !== undefined && (
        <>
          <table className={styles.table}>
            <thead>
              <tr>
                <th scope="col">Quando</th>
                <th scope="col">Chi</th>
                <th scope="col">Azione</th>
                <th scope="col">Contenuto</th>
              </tr>
            </thead>
            <tbody>
              {list.data.data.map((e) => (
                <tr key={e.id}>
                  <td>{formatDateTime(e.created_at)}</td>
                  <td>{e.username ?? '—'}</td>
                  <td>{e.action}</td>
                  <td>
                    {ENTITY_LABELS[e.entity_type] ?? e.entity_type}
                    {e.entity_id !== null && ` #${String(e.entity_id)}`}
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
    </>
  );
}

/** Stato e applicazione delle migrazioni (S3), senza SSH. */
export function SystemPage() {
  const status = useApi<{ migrations: Schemas['Migration'][] }>(
    ['migrations'],
    '/api/admin/system/migrations',
  );
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const migrate = useAction(
    () => sendJson<{ applied: string[] }>('POST', '/api/admin/system/migrate'),
    ['migrations'],
  );
  const pending = status.data?.migrations.filter((m) => !m.applied) ?? [];
  return (
    <>
      <PageHeader title="Sistema" />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <h2>Migrazioni del database</h2>
      {status.data !== undefined && (
        <>
          <p>
            {pending.length === 0
              ? 'Il database è aggiornato.'
              : `${String(pending.length)} migrazioni da applicare.`}
          </p>
          <table className={styles.table}>
            <thead>
              <tr>
                <th scope="col">Versione</th>
                <th scope="col">Nome</th>
                <th scope="col">Stato</th>
              </tr>
            </thead>
            <tbody>
              {status.data.migrations.map((m) => (
                <tr key={m.version}>
                  <td>{m.version}</td>
                  <td>{m.name}</td>
                  <td>{m.applied ? 'Applicata' : 'Da applicare'}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <div className={styles.toolbar} style={{ marginTop: '1rem' }}>
            <Button
              variant="primary"
              disabled={pending.length === 0 || migrate.isPending}
              onClick={() => {
                migrate.mutate(undefined, {
                  onSuccess: (r) => {
                    setNotice({
                      kind: 'ok',
                      text: `Migrazioni applicate: ${r.applied.join(', ') || 'nessuna'}.`,
                    });
                  },
                  onError: (e) => {
                    setNotice({ kind: 'error', text: errorMessage(e) });
                  },
                });
              }}
            >
              Applica le migrazioni
            </Button>
          </div>
        </>
      )}
      <p className={styles.hint}>
        Data e ora: {formatDateTime(new Date().toISOString())} (Europe/Rome).
      </p>
    </>
  );
}
