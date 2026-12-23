import { StrictMode, Suspense, lazy } from 'react';
import { createRoot } from 'react-dom/client';
import { basePath } from './shared/basePath';
import { ErrorBoundary } from './shared/ErrorBoundary';
import { readInitialState } from './shared/initialState';
import { installPreloadRecovery } from './shared/preloadError';
import SiteApp from './site/SiteApp';
import '@fontsource-variable/inter';
import './shared/global.css';

// Pannello di amministrazione e setup in un chunk separato (§9.2), caricato solo sotto /admin e /setup.
const AdminApp = lazy(() => import('./admin/AdminApp'));

installPreloadRecovery();

const root = document.getElementById('root');
if (root === null) {
  throw new Error('Elemento #root non trovato');
}

const initial = readInitialState();
const path = window.location.pathname.slice(basePath().length) || '/';
const isAdmin = path === '/setup' || path === '/admin' || path.startsWith('/admin/');

createRoot(root).render(
  <StrictMode>
    <ErrorBoundary>
      {isAdmin ? (
        <Suspense fallback={<p role="status">Caricamento…</p>}>
          <AdminApp />
        </Suspense>
      ) : (
        <SiteApp initial={initial} />
      )}
    </ErrorBoundary>
  </StrictMode>,
);
