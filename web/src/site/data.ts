import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import { createContext, useContext } from 'react';
import {
  ApiError,
  getJson,
  postPublic,
  resetCsrfToken,
  sendJson,
  type Schemas,
} from '../shared/api';
import type { InitialState, PageState } from '../shared/initialState';

export type Site = Schemas['Site'];

/** Stato iniziale della shell, valido solo per il primo indirizzo visitato (path e query). */
export const InitialContext = createContext<(InitialState & { search?: string }) | null>(null);

export function useSite(): Site | undefined {
  const initial = useContext(InitialContext);
  return useQuery({
    queryKey: ['site'],
    queryFn: () => getJson<Site>('/api/site'),
    initialData: initial?.site,
    staleTime: 60_000,
  }).data;
}

/** Risultato della risoluzione di un path: pagina, redirect o errore (§7 /api/resolve). */
export type Resolved = PageState | { redirect: { location: string; status: number } };

const PROBLEMS = { 401: 'login-required', 404: 'not-found', 410: 'gone' } as const;

async function resolve(path: string, search: string): Promise<Resolved> {
  const params = new URLSearchParams(search);
  params.delete('path');
  const query = params.toString();
  try {
    return await getJson<Resolved>(
      `/api/resolve?path=${encodeURIComponent(path)}${query === '' ? '' : `&${query}`}`,
    );
  } catch (error) {
    if (error instanceof ApiError && error.status in PROBLEMS) {
      return { problem: PROBLEMS[error.status as keyof typeof PROBLEMS] };
    }
    throw error;
  }
}

/** Query di risoluzione, condivisa da pagina, layout e prefetch dei link. */
export function resolveQuery(path: string, search: string) {
  return {
    queryKey: ['resolve', path, search],
    queryFn: () => resolve(path, search),
    staleTime: 30_000,
  };
}

/** Durante il caricamento di una nuova pagina resta visibile la precedente (isPlaceholderData). */
export function useResolved(path: string, search: string) {
  const initial = useContext(InitialContext);
  const isInitial = initial !== null && initial.path === path && (initial.search ?? '') === search;
  return useQuery({
    ...resolveQuery(path, search),
    initialData: isInitial ? initial.page : undefined,
    placeholderData: keepPreviousData,
  });
}

/**
 * Visita della pagina corrente (P22): con il token della risoluzione la registra (il server la conta
 * una volta al giorno), senza token legge solo il totale del sito. Una richiesta per pagina visitata.
 */
export function useVisit(token: string | null, enabled: boolean) {
  return useQuery({
    enabled,
    queryKey: ['visit', token],
    queryFn: async (): Promise<Schemas['VisitResult']> =>
      token === null
        ? { ...(await getJson<Schemas['VisitSummary']>('/api/visits')), counted: false, page: null }
        : postPublic<Schemas['VisitResult']>('/api/visits', { token }),
    staleTime: Infinity,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
    retry: false,
  }).data;
}

/** Login, logout e invalidazione dei dati che dipendono dall'utente (menu, blocchi, contenuti riservati). */
export function useAuthActions() {
  const client = useQueryClient();
  const refresh = async (): Promise<void> => {
    await client.invalidateQueries();
  };
  return {
    login: async (username: string, password: string): Promise<Schemas['LoginResponse']> => {
      const result = await sendJson<Schemas['LoginResponse']>('POST', '/api/auth/login', {
        username,
        password,
      });
      await refresh();
      return result;
    },
    logout: async (): Promise<void> => {
      await sendJson('POST', '/api/auth/logout');
      resetCsrfToken();
      await refresh();
    },
    refresh,
  };
}
