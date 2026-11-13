import { StrictMode, Suspense, lazy } from 'react';
import { createRoot } from 'react-dom/client';
import { basePath } from './shared/basePath';
import { readInitialState } from './shared/initialState';
import SiteApp from './site/SiteApp';
import '@fontsource-variable/inter';
import './shared/global.css';

// Pannello di amministrazione e setup in un chunk separato (§9.2), caricato solo sotto /admin e /setup.
const AdminApp = lazy(() => import('./admin/AdminApp'));

const root = document.getElementById('root');
if (root === null) {
  throw new Error('Elemento #root non trovato');
}

const initial = readInitialState();
const path = window.location.pathname.slice(basePath().length) || '/';
const isAdmin = path === '/setup' || path === '/admin' || path.startsWith('/admin/');

createRoot(root).render(
  <StrictMode>
    {isAdmin ? (
      <Suspense fallback={null}>
        <AdminApp />
      </Suspense>
    ) : (
      <SiteApp initial={initial} />
    )}
  </StrictMode>,
);
