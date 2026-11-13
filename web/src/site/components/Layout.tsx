import { useState, type SubmitEvent, type ReactNode } from 'react';
import { cx } from '../../shared/cx';
import { Link, useLocation, useNavigate } from 'react-router';
import { useSite } from '../data';
import { Blocks, SocialLinks } from './Blocks';
import formStyles from './Forms.module.css';
import styles from './Layout.module.css';
import { Nav } from './Nav';
import { RichHtml } from './RichHtml';

/**
 * Ref di header e footer fissi: ne pubblica l'altezza in una variabile CSS sulla radice del documento,
 * usata da `scroll-padding-*` perché ancore e focus non finiscano sotto di loro. L'altezza cambia con
 * tagline, menu, contenuto del footer e larghezza della finestra: si osserva con ResizeObserver.
 */
function trackHeight(variable: string) {
  return (element: HTMLElement | null): (() => void) | undefined => {
    if (element === null || typeof ResizeObserver === 'undefined') {
      return undefined;
    }
    const root = document.documentElement;
    const observer = new ResizeObserver(() => {
      root.style.setProperty(variable, `${String(element.offsetHeight)}px`);
    });
    observer.observe(element);
    return () => {
      observer.disconnect();
      root.style.removeProperty(variable);
    };
  };
}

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
  if (site === undefined) {
    return (
      <p role="status" className={styles.loading}>
        Caricamento…
      </p>
    );
  }
  const { settings, menu, blocks } = site;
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
      <div className={cx(styles.body, blocks.sidebar.length > 0 ? styles.withSidebar : '')}>
        <main id="contenuto" className={styles.main} tabIndex={-1}>
          {children}
        </main>
        {blocks.sidebar.length > 0 && (
          <aside className={styles.sidebar} aria-label="Barra laterale">
            <Blocks blocks={blocks.sidebar} socialLinks={settings.social_links} />
          </aside>
        )}
      </div>
      <footer className={styles.footer} ref={trackFooterHeight}>
        <div className={styles.footerInner}>
          <Blocks blocks={blocks.footer} socialLinks={settings.social_links} />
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
