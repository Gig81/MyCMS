import { Link } from 'react-router';
import type { Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import { PageHeader, formatDateTime, useApi } from '../ui';

/** Dashboard (A2): ultimi articoli modificati, ultimi 404, messaggi nuovi, scorciatoie. */
export function DashboardPage() {
  const articles = useApi<{ data: Schemas['AdminArticleSummary'][] }>(
    ['articles', 'dashboard'],
    '/api/admin/articles?per_page=5&sort=-updated_at',
  );
  const notFound = useApi<{ data: Schemas['NotFoundEntry'][] }>(
    ['not-found', 'dashboard'],
    '/api/admin/not-found?per_page=5&sort=-last_seen_at',
  );
  const messages = useApi<{ meta: { new: number } }>(
    ['contact-messages', 'dashboard'],
    '/api/admin/contact-messages?per_page=1&status=new',
  );
  const newMessages = messages.data?.meta.new ?? 0;

  return (
    <>
      <PageHeader title="Dashboard" />
      <div className={styles.cards}>
        <section className={styles.card} aria-labelledby="dash-scorciatoie">
          <h2 id="dash-scorciatoie">Scorciatoie</h2>
          <ul>
            <li>
              <Link to="/admin/articoli/nuovo">Scrivi un articolo</Link>
            </li>
            <li>
              <Link to="/admin/album/nuovo">Crea un album</Link>
            </li>
            <li>
              <Link to="/admin/media">Carica immagini</Link>
            </li>
            <li>
              <Link to="/admin/menu">Modifica il menu</Link>
            </li>
          </ul>
        </section>
        <section className={styles.card} aria-labelledby="dash-messaggi">
          <h2 id="dash-messaggi">Messaggi</h2>
          <p>
            {newMessages === 0
              ? 'Nessun messaggio nuovo.'
              : `${String(newMessages)} ${newMessages === 1 ? 'messaggio nuovo' : 'messaggi nuovi'}.`}{' '}
            <Link to="/admin/messaggi">Vai ai messaggi</Link>
          </p>
        </section>
        <section className={styles.card} aria-labelledby="dash-articoli">
          <h2 id="dash-articoli">Ultimi articoli modificati</h2>
          <ul>
            {articles.data?.data.map((a) => (
              <li key={a.id}>
                <Link to={`/admin/articoli/${String(a.id)}`}>{a.title}</Link>{' '}
                <span className={styles.muted}>{formatDateTime(a.updated_at)}</span>
              </li>
            ))}
          </ul>
        </section>
        <section className={styles.card} aria-labelledby="dash-404">
          <h2 id="dash-404">Ultimi 404</h2>
          {notFound.data?.data.length === 0 && <p className={styles.muted}>Nessuno.</p>}
          <ul>
            {notFound.data?.data.map((n) => (
              <li key={n.id}>
                {n.path}{' '}
                <span className={styles.muted}>
                  ({n.hits} · {formatDateTime(n.last_seen_at)})
                </span>
              </li>
            ))}
          </ul>
          <Link to="/admin/redirect">Gestisci i redirect</Link>
        </section>
      </div>
    </>
  );
}
