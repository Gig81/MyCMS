import { useCallback, useState, type SubmitEvent, type ReactNode } from 'react';
import { cx } from '../../shared/cx';
import { trackHeight } from '../../shared/trackHeight';
import { Link, useLocation, useNavigate } from 'react-router';
import { useResolved, useSite, useVisit } from '../data';
import { SidebarContext } from '../layoutContext';
import { useLinkPrefetch } from '../usePrefetch';
import { ThemeSelector } from './ThemeSelector';
import { Blocks, SocialLinks } from './Blocks';
import formStyles from './Forms.module.css';
import styles from './Layout.module.css';
import { Nav } from './Nav';
import { RichHtml } from './RichHtml';

const trackHeaderHeight = trackHeight('--header-height');

/**
 * Header compatto dopo lo scroll: lo decidono due sentinelle in cima alla pagina, senza ascoltare lo
 * scroll. Si compatta superata la sentinella alta e torna normale solo in cima: l'isteresi evita che
 * il cambio di altezza lo faccia oscillare.
 */
function useCompactHeader() {
  const [compact, setCompact] = useState(false);
  const ref = useCallback((element: HTMLDivElement | null) => {
    if (element === null || typeof IntersectionObserver === 'undefined') return undefined;
    const [top, far] = Array.from(element.children);
    if (top === undefined || far === undefined) return undefined;
    const observer = new IntersectionObserver((entries) => {
      for (const entry of entries) {
        if (entry.target === top && entry.isIntersecting) setCompact(false);
        if (entry.target === far && !entry.isIntersecting) setCompact(true);
      }
    });
    observer.observe(top);
    observer.observe(far);
    return () => {
      observer.disconnect();
    };
  }, []);
  return [compact, ref] as const;
}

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
  const { data: page, isPlaceholderData: busy } = useResolved(location.pathname, location.search);
  const [compact, sentinels] = useCompactHeader();
  const prefetch = useLinkPrefetch();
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
    <div className={styles.page} {...prefetch}>
      <div ref={sentinels} className={styles.sentinels} aria-hidden="true">
        <div className={styles.sentinelTop} />
        <div className={styles.sentinelFar} />
      </div>
      {busy && (
        <div className={styles.progress} role="progressbar" aria-label="Caricamento della pagina" />
      )}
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
      <header className={cx(styles.header, compact ? styles.compact : '')} ref={trackHeaderHeight}>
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
        <main id="contenuto" className={styles.main} tabIndex={-1} aria-busy={busy}>
          <SidebarContext.Provider value={sidebar.length > 0}>{children}</SidebarContext.Provider>
        </main>
        {sidebar.length > 0 && (
          <aside className={styles.sidebar} aria-label="Barra laterale">
            <Blocks blocks={sidebar} visits={visits} />
          </aside>
        )}
      </div>
      <footer className={styles.footer}>
        <div className={styles.footerInner}>
          <Blocks blocks={footer} visits={visits} />
          {blocks.footer.every((b) => b.type !== 'social_links') && (
            <SocialLinks links={settings.social_links} />
          )}
          {settings.footer_html !== '' && (
            <RichHtml html={settings.footer_html} className="prose" />
          )}
          <ThemeSelector />
        </div>
      </footer>
    </div>
  );
}
