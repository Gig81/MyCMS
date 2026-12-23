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

type VariantsResult = { processed: number; remaining: number; failed: number };

/**
 * Varianti mancanti delle immagini caricate con regole precedenti (M4): il server ne elabora poche per
 * richiesta (limiti di CPU dell'hosting, §3), quindi si richiama l'endpoint finché ne restano.
 */
function MediaVariants() {
  const [running, setRunning] = useState(false);
  const [progress, setProgress] = useState<{ processed: number; failed: number } | null>(null);
  const [result, setResult] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);

  const run = async () => {
    setRunning(true);
    setResult(null);
    let processed = 0;
    let failed = 0;
    setProgress({ processed, failed });
    try {
      for (;;) {
        const r = await sendJson<VariantsResult>('POST', '/api/admin/system/media-variants');
        processed += r.processed;
        failed += r.failed;
        setProgress({ processed, failed });
        if (r.remaining === 0) break;
        // Il server completa almeno un'immagine per richiesta: se non avanza, ci si ferma.
        if (r.processed === 0 && r.failed === 0) {
          throw new Error('Il server non è riuscito ad avanzare: riprova più tardi.');
        }
      }
      setResult({
        kind: failed === 0 ? 'ok' : 'error',
        text:
          `Immagini aggiornate: ${String(processed)}.` +
          (failed === 0 ? '' : ` Non elaborabili: ${String(failed)} (dettagli nel log).`),
      });
    } catch (e) {
      setResult({ kind: 'error', text: errorMessage(e) });
    } finally {
      setRunning(false);
      setProgress(null);
    }
  };

  return (
    <>
      <h2>Varianti delle immagini</h2>
      <p>
        Genera le versioni ridotte che mancano alle immagini caricate con versioni precedenti. Si
        può ripetere senza rischi: le immagini già complete vengono saltate.
      </p>
      {result !== null && <Notice kind={result.kind}>{result.text}</Notice>}
      <div className={styles.toolbar}>
        <Button variant="primary" disabled={running} onClick={() => void run()}>
          Genera le varianti mancanti
        </Button>
        <span role="status" aria-live="polite">
          {progress !== null && `In corso: ${String(progress.processed)} immagini elaborate…`}
        </span>
      </div>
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
      <MediaVariants />
      <p className={styles.hint}>
        Data e ora: {formatDateTime(new Date().toISOString())} (Europe/Rome).
      </p>
    </>
  );
}
