import { QueryClient, QueryClientProvider, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { BrowserRouter, Link, NavLink, Navigate, Route, Routes } from 'react-router';
import { ApiError, getJson, resetCsrfToken, sendJson, type Schemas } from '../shared/api';
import { basePath } from '../shared/basePath';
import { cx } from '../shared/cx';
import { trackHeight } from '../shared/trackHeight';
import styles from './admin.module.css';
import { clearDrafts } from './draft';
import { TextInput } from './fields';
import { AlbumEditPage, AlbumsPage } from './pages/AlbumsPage';
import { ArticleEditPage } from './pages/ArticleEditPage';
import { ArticlesPage } from './pages/ArticlesPage';
import { AuditPage, SystemPage } from './pages/SystemPages';
import { BlocksPage } from './pages/BlocksPage';
import { CategoriesPage } from './pages/CategoriesPage';
import { DashboardPage } from './pages/DashboardPage';
import { MediaPage } from './pages/MediaPage';
import { MenuPage } from './pages/MenuPage';
import { MessagesPage } from './pages/MessagesPage';
import { RedirectsPage } from './pages/RedirectsPage';
import { VisitsPage } from './pages/VisitsPage';
import { SettingsPage } from './pages/SettingsPage';
import { SetupPage } from './pages/SetupPage';
import { TagsPage } from './pages/TagsPage';
import { UsersPage } from './pages/UsersPage';
import { Button, Notice, errorMessage, useApi } from './ui';
import {
  LEAVE_QUESTION,
  UnsavedProvider,
  installHistoryGuard,
  useUnsavedRegistry,
} from './unsaved';

// Prima che il router registri il suo listener di popstate (modifiche non salvate, A4).
installHistoryGuard();

type CurrentUser = Schemas['CurrentUser'];

/** Utente corrente: null se non autenticato. */
function useMe() {
  return useQuery({
    queryKey: ['me'],
    queryFn: async () => {
      try {
        return (await getJson<{ user: CurrentUser }>('/api/auth/me')).user;
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) return null;
        throw error;
      }
    },
    retry: false,
  });
}

function LoginScreen() {
  const client = useQueryClient();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const submit = async (event: SubmitEvent) => {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await sendJson('POST', '/api/auth/login', { username, password });
      await client.invalidateQueries();
    } catch (e) {
      setError(
        e instanceof ApiError && e.code === 'too-many-requests'
          ? 'Troppi tentativi: riprova tra qualche minuto.'
          : errorMessage(e),
      );
    } finally {
      setBusy(false);
    }
  };
  return (
    <main className={styles.loginBox}>
      <h1>Amministrazione</h1>
      {error !== null && <Notice kind="error">{error}</Notice>}
      <form
        className={styles.form}
        onSubmit={(e) => void submit(e)}
        aria-label="Accesso all'amministrazione"
      >
        <TextInput
          label="Username o email"
          autoComplete="username"
          required
          value={username}
          onChange={setUsername}
        />
        <TextInput
          label="Password"
          type="password"
          autoComplete="current-password"
          required
          value={password}
          onChange={setPassword}
        />
        <Button type="submit" variant="primary" disabled={busy}>
          Accedi
        </Button>
      </form>
      <p>
        <a href={`${basePath()}/accedi`}>Password dimenticata?</a>
      </p>
    </main>
  );
}

/** Cambio password obbligatorio (A1, must_change_password). */
function ChangePasswordScreen() {
  const client = useQueryClient();
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const submit = async (event: SubmitEvent) => {
    event.preventDefault();
    try {
      await sendJson('PUT', '/api/auth/password', {
        current_password: current,
        new_password: next,
      });
      await client.invalidateQueries();
    } catch (e) {
      setErrors(
        e instanceof ApiError && e.problem.errors !== undefined
          ? e.problem.errors
          : { current_password: errorMessage(e) },
      );
    }
  };
  return (
    <main className={styles.loginBox}>
      <h1>Nuova password</h1>
      <p>Prima di continuare devi scegliere una nuova password (almeno 12 caratteri).</p>
      <form className={styles.form} onSubmit={(e) => void submit(e)} aria-label="Cambio password">
        <TextInput
          label="Password attuale"
          type="password"
          autoComplete="current-password"
          value={current}
          onChange={setCurrent}
          error={errors.current_password}
        />
        <TextInput
          label="Nuova password"
          type="password"
          autoComplete="new-password"
          value={next}
          onChange={setNext}
          error={errors.new_password}
        />
        <Button type="submit" variant="primary">
          Salva
        </Button>
      </form>
    </main>
  );
}

const NAV: { to: string; label: string }[] = [
  { to: '/admin', label: 'Dashboard' },
  { to: '/admin/articoli', label: 'Articoli' },
  { to: '/admin/categorie', label: 'Categorie' },
  { to: '/admin/tag', label: 'Tag' },
  { to: '/admin/menu', label: 'Menu' },
  { to: '/admin/media', label: 'Media' },
  { to: '/admin/album', label: 'Album' },
  { to: '/admin/blocchi', label: 'Blocchi' },
  { to: '/admin/messaggi', label: 'Messaggi' },
  { to: '/admin/visite', label: 'Visite' },
  { to: '/admin/redirect', label: 'Redirect e 404' },
  { to: '/admin/utenti', label: 'Utenti' },
  { to: '/admin/impostazioni', label: 'Impostazioni' },
  { to: '/admin/registro', label: 'Registro' },
  { to: '/admin/sistema', label: 'Sistema' },
];

const trackTopbarHeight = trackHeight('--admin-topbar-height');

/**
 * Dopo il caricamento di una nuova versione, finché le migrazioni non sono applicate il sito
 * risponde 503: lo si dice subito, con il link alla pagina da cui applicarle (S3).
 * Stessa chiave della pagina Sistema, che la invalida dopo l'applicazione.
 */
function PendingMigrationsNotice() {
  const status = useApi<{ migrations: Schemas['Migration'][] }>(
    ['migrations'],
    '/api/admin/system/migrations',
  );
  const pending = status.data?.migrations.filter((m) => !m.applied).length ?? 0;
  if (pending === 0) return null;
  return (
    <Notice kind="error">
      Il database va aggiornato ({pending === 1 ? '1 migrazione' : `${String(pending)} migrazioni`}{' '}
      da applicare): finché non lo fai il sito risponde «Sito in aggiornamento».{' '}
      <Link to="/admin/sistema">Vai a Sistema → Applica le migrazioni</Link>
    </Notice>
  );
}

function AdminShell({ user }: { user: CurrentUser }) {
  const client = useQueryClient();
  const messages = useQuery({
    queryKey: ['contact-messages', 'badge'],
    queryFn: () => getJson<{ meta: { new: number } }>('/api/admin/contact-messages?per_page=1'),
    refetchInterval: 120_000,
  });
  const unsaved = useUnsavedRegistry();
  const logout = async () => {
    if (unsaved.any() && !window.confirm(LEAVE_QUESTION)) return;
    await sendJson('POST', '/api/auth/logout');
    // Le bozze locali non devono restare su un computer condiviso dopo l'uscita.
    clearDrafts();
    resetCsrfToken();
    await client.invalidateQueries();
  };
  const newMessages = messages.data?.meta.new ?? 0;

  return (
    <div className={styles.shell}>
      <nav className={styles.sidebar} aria-label="Amministrazione">
        <a className={styles.brand} href={`${basePath()}/`}>
          MyCms
        </a>
        <ul className={styles.navList}>
          {NAV.map((item) => (
            <li key={item.to}>
              <NavLink
                to={item.to}
                end={item.to === '/admin'}
                className={({ isActive }) => cx(styles.navLink, isActive && styles.navActive)}
              >
                {item.label}
                {item.to === '/admin/messaggi' && newMessages > 0 && (
                  <span className={styles.badge}>
                    {newMessages}
                    <span className="visually-hidden"> nuovi</span>
                  </span>
                )}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
      <div className={styles.main}>
        <div className={styles.topbar} ref={trackTopbarHeight}>
          <span>{user.display_name}</span>
          <a href={`${basePath()}/`}>Vai al sito</a>
          <Button variant="link" onClick={() => void logout()}>
            Esci
          </Button>
        </div>
        <main>
          <PendingMigrationsNotice />
          <Routes>
            <Route path="/admin" element={<DashboardPage />} />
            <Route path="/admin/articoli" element={<ArticlesPage />} />
            <Route path="/admin/articoli/nuovo" element={<ArticleEditPage />} />
            <Route path="/admin/articoli/:id" element={<ArticleEditPage />} />
            <Route path="/admin/categorie" element={<CategoriesPage />} />
            <Route path="/admin/tag" element={<TagsPage />} />
            <Route path="/admin/menu" element={<MenuPage />} />
            <Route path="/admin/media" element={<MediaPage />} />
            <Route path="/admin/album" element={<AlbumsPage />} />
            <Route path="/admin/album/nuovo" element={<AlbumEditPage />} />
            <Route path="/admin/album/:id" element={<AlbumEditPage />} />
            <Route path="/admin/blocchi" element={<BlocksPage />} />
            <Route path="/admin/messaggi" element={<MessagesPage />} />
            <Route path="/admin/visite" element={<VisitsPage />} />
            <Route path="/admin/redirect" element={<RedirectsPage />} />
            <Route path="/admin/utenti" element={<UsersPage currentUserId={user.id} />} />
            <Route path="/admin/impostazioni" element={<SettingsPage />} />
            <Route path="/admin/registro" element={<AuditPage />} />
            <Route path="/admin/sistema" element={<SystemPage />} />
            <Route path="*" element={<Navigate to="/admin" replace />} />
          </Routes>
        </main>
      </div>
    </div>
  );
}

function AdminGate() {
  const me = useMe();
  if (me.isPending) {
    return <p role="status">Caricamento…</p>;
  }
  if (me.isError) {
    return <Notice kind="error">Impossibile contattare il server.</Notice>;
  }
  const user = me.data;
  if (user === null) {
    return <LoginScreen />;
  }
  if (user.role !== 'admin') {
    return (
      <main className={styles.loginBox}>
        <h1>Accesso negato</h1>
        <p>Il tuo account non ha i permessi di amministrazione.</p>
        <a href={`${basePath()}/`}>Torna al sito</a>
      </main>
    );
  }
  if (user.must_change_password) {
    return <ChangePasswordScreen />;
  }
  return (
    <UnsavedProvider>
      <AdminShell user={user} />
    </UnsavedProvider>
  );
}

function AdminRoutes() {
  return (
    <Routes>
      <Route path="/setup" element={<SetupPage />} />
      <Route path="*" element={<AdminGate />} />
    </Routes>
  );
}

/** Pannello di amministrazione (A1–A17) e setup del primo admin (S2), in un chunk separato. */
export default function AdminApp() {
  const [client] = useState(
    () =>
      new QueryClient({ defaultOptions: { queries: { retry: 1, refetchOnWindowFocus: false } } }),
  );
  // BrowserRouter e non un data router: il codice del data router finirebbe nel chunk del sito (§9.2).
  return (
    <QueryClientProvider client={client}>
      <BrowserRouter basename={basePath() === '' ? '/' : basePath()}>
        <AdminRoutes />
      </BrowserRouter>
    </QueryClientProvider>
  );
}
