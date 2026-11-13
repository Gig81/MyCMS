import { useEffect, useRef } from 'react';
import { useLocation, useNavigate } from 'react-router';
import { useResolved, useSite, type Resolved } from './data';
import { isExternal } from './format';
import {
  AlbumIndexView,
  AlbumView,
  ArticleView,
  CategoryView,
  ContactView,
  HomeView,
  LoginView,
  PasswordResetView,
  ProblemView,
  SearchView,
  TagView,
} from './views/Views';

function title(page: Resolved | undefined, siteTitle: string): string {
  if (page === undefined || 'redirect' in page) {
    return siteTitle;
  }
  if ('problem' in page) {
    const label =
      page.problem === 'login-required'
        ? 'Accesso riservato'
        : page.problem === 'gone'
          ? 'Pagina rimossa'
          : 'Pagina non trovata';
    return `${label} · ${siteTitle}`;
  }
  if (page.type === 'app') {
    return siteTitle;
  }
  return page.meta.title !== '' && page.meta.title !== siteTitle
    ? `${page.meta.title} · ${siteTitle}`
    : siteTitle;
}

function setMeta(selector: string, attribute: string, value: string | null): void {
  const element = document.head.querySelector(selector);
  if (element !== null && value !== null) {
    element.setAttribute(attribute, value);
  }
}

/**
 * Contenuto della pagina corrente, da /api/resolve (o dallo stato iniziale della shell al primo
 * caricamento). Gestisce i redirect, aggiorna title e meta e, a ogni navigazione, porta il focus sul
 * contenuto e la pagina in cima (§9.4).
 */
export function Page() {
  const location = useLocation();
  const navigate = useNavigate();
  const site = useSite();
  const { data, isPending, isError } = useResolved(location.pathname, location.search);
  const firstRender = useRef(true);

  useEffect(() => {
    if (data === undefined || !('redirect' in data)) {
      return;
    }
    const target = data.redirect.location;
    if (isExternal(target)) {
      window.location.replace(target);
    } else {
      void navigate(target, { replace: true });
    }
  }, [data, navigate]);

  useEffect(() => {
    document.title = title(data, site?.settings.title ?? '');
    if (data !== undefined && 'meta' in data) {
      setMeta('meta[name="description"]', 'content', data.meta.description);
      setMeta(
        'meta[name="robots"]',
        'content',
        data.meta.robots === 'noindex' ? 'noindex, nofollow' : 'index, follow',
      );
    }
  }, [data, site?.settings.title]);

  useEffect(() => {
    if (firstRender.current) {
      firstRender.current = false;
      return;
    }
    window.scrollTo(0, 0);
    document.getElementById('contenuto')?.focus({ preventScroll: true });
  }, [location.pathname]);

  if (isError) {
    return (
      <>
        <h1>Errore</h1>
        <p role="alert">Impossibile caricare la pagina: controlla la connessione e riprova.</p>
      </>
    );
  }
  if (isPending || 'redirect' in data) {
    return (
      <p role="status" aria-live="polite">
        Caricamento…
      </p>
    );
  }
  if ('problem' in data) {
    return <ProblemView problem={data.problem} />;
  }

  switch (data.type) {
    case 'home':
      return <HomeView data={data.data} />;
    case 'article':
      return <ArticleView data={data.data} />;
    case 'category':
      return <CategoryView data={data.data} />;
    case 'tag':
      return <TagView data={data.data} />;
    case 'search':
      return <SearchView data={data.data} />;
    case 'album_index':
      return <AlbumIndexView data={data.data} />;
    case 'album':
      return <AlbumView data={data.data} />;
    case 'contact':
      return <ContactView data={data.data} />;
    case 'login':
      return <LoginView />;
    case 'password_reset':
      return <PasswordResetView />;
    default:
      return <ProblemView problem="not-found" />;
  }
}
