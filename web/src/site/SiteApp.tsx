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
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: { queries: { retry: 1, refetchOnWindowFocus: false } },
      }),
  );
  return (
    <QueryClientProvider client={client}>
      <InitialContext.Provider value={initial}>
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
