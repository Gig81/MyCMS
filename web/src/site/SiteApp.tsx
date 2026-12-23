import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useState } from 'react';
import { BrowserRouter, Route, Routes } from 'react-router';
import { basePath } from '../shared/basePath';
import type { InitialState } from '../shared/initialState';
import { Layout } from './components/Layout';
import { InitialContext } from './data';
import { Page } from './Page';

/** Sito pubblico (P1–P18). Il router lavora sotto il prefisso di installazione (§8). */
export default function SiteApp({ initial }: { initial: InitialState | null }) {
  // La shell ha risolto il primo indirizzo con la sua query (?page=): vale solo per quello.
  const [state] = useState(() =>
    initial === null ? null : { ...initial, search: window.location.search },
  );
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: { queries: { retry: 1, refetchOnWindowFocus: false } },
      }),
  );
  return (
    <QueryClientProvider client={client}>
      <InitialContext.Provider value={state}>
        <BrowserRouter basename={basePath() === '' ? '/' : basePath()}>
          <Routes>
            <Route
              path="*"
              element={
                <Layout>
                  <Page />
                </Layout>
              }
            />
          </Routes>
        </BrowserRouter>
      </InitialContext.Provider>
    </QueryClientProvider>
  );
}
