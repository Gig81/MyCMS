import { useState, type SubmitEvent, type ReactNode } from 'react';
import { cx } from '../../shared/cx';
import { trackHeight } from '../../shared/trackHeight';
import { Link, useLocation, useNavigate } from 'react-router';
import { useResolved, useSite, useVisit } from '../data';
import { Blocks, SocialLinks } from './Blocks';
import formStyles from './Forms.module.css';
import styles from './Layout.module.css';
import { Nav } from './Nav';
import { RichHtml } from './RichHtml';

const trackHeaderHeight = trackHeight('--header-height');
const trackFooterHeight = trackHeight('--footer-height');

function SearchForm() {
  const navigate = useNavigate();
  const location = useLocation();
  const [query, setQuery] = useState(() =>
    location.pathname === '/cerca' ? (new URLSearchParams(location.search).get('q') ?? '') : '',
  );
  const submit = (event: SubmitEvent) => {
    event.preventDefault();
    void navigate(`/cerca?q=${encodeURIComponent(query.trim())}`);
  };
  return (
    <form role="search" className={formStyles.search} onSubmit={submit}>
      <label htmlFor="cerca-testo" className="visually-hidden">
        Cerca nel sito
      </label>
      <input
        id="cerca-testo"
        type="search"
        name="q"
        className={formStyles.input}
        placeholder="Cerca…"
        value={query}
        onChange={(e) => {
          setQuery(e.target.value);
        }}
      />
      <button type="submit" className={formStyles.button}>
        Cerca
      </button>
    </form>
  );
}

/**
 * Struttura della pagina (P1): header con titolo, tagline, menu e ricerca; contenuto; sidebar con i
 * blocchi; footer con blocchi, testo e profili. Landmark e link "Vai al contenuto" (§9.4).
 */
export function Layout({ children }: { children: ReactNode }) {
  const site = useSite();
  const location = useLocation();
  // Stessa query di Page: nessuna richiesta in più. Serve per la colonna destra della pagina (P21) e
  // per registrare la visita (P22).
  const { data: page } = useResolved(location.pathname, location.search);
  const loaded = page !== undefined && !('redirect' in page);
  const resolved = loaded && 'meta' in page ? page : null;
  const visits = useVisit(resolved?.visit ?? null, loaded);
  if (site === undefined) {
    return (
      <p role="status" className={styles.loading}>
        Caricamento…
      </p>
    );
  }
  const { settings, menu, blocks } = site;
  const pageSidebar = resolved?.sidebar ?? null;
  const hideVisits = pageSidebar?.show_visits === false;
  const globalSidebar = blocks.sidebar.filter((b) => !hideVisits || b.type !== 'visit_counter');
  const sidebar =
    pageSidebar === null
      ? globalSidebar
      : pageSidebar.mode === 'replace'
        ? pageSidebar.blocks
        : [...pageSidebar.blocks, ...globalSidebar];
  const footer = blocks.footer.filter((b) => !hideVisits || b.type !== 'visit_counter');
  return (
    <div className={styles.page}>
      <a
        href="#contenuto"
        className={styles.skip}
        onClick={(event) => {
          // Con <base href> un'ancora "#..." punterebbe alla home: si sposta il focus a mano.
          event.preventDefault();
          document.getElementById('contenuto')?.focus();
        }}
      >
        Vai al contenuto
      </a>
      <header className={styles.header} ref={trackHeaderHeight}>
        <div className={styles.headerInner}>
          <div className={styles.brand}>
            <Link to="/" className={styles.siteTitle}>
              {settings.title}
            </Link>
            {settings.tagline !== '' && <p className={styles.tagline}>{settings.tagline}</p>}
          </div>
          <SearchForm />
          <Nav items={menu} />
        </div>
      </header>
      <div className={cx(styles.body, sidebar.length > 0 ? styles.withSidebar : '')}>
        <main id="contenuto" className={styles.main} tabIndex={-1}>
          {children}
        </main>
        {sidebar.length > 0 && (
          <aside className={styles.sidebar} aria-label="Barra laterale">
            <Blocks blocks={sidebar} visits={visits} />
          </aside>
        )}
      </div>
      <footer className={styles.footer} ref={trackFooterHeight}>
        <div className={styles.footerInner}>
          <Blocks blocks={footer} visits={visits} />
          {blocks.footer.every((b) => b.type !== 'social_links') && (
            <SocialLinks links={settings.social_links} />
          )}
          {settings.footer_html !== '' && (
            <RichHtml html={settings.footer_html} className="prose" />
          )}
        </div>
      </footer>
    </div>
  );
}
