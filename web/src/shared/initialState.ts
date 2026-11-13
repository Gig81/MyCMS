import type { Schemas } from './api';

/** Pagina risolta dal server: contenuto oppure errore (404, 401, 410). */
export type ResolvedPage =
  | Schemas['ResolvedHome']
  | Schemas['ResolvedArticle']
  | Schemas['ResolvedCategory']
  | Schemas['ResolvedTag']
  | Schemas['ResolvedSearch']
  | Schemas['ResolvedAlbumIndex']
  | Schemas['ResolvedAlbum']
  | Schemas['ResolvedContact']
  | Schemas['ResolvedPage'];

export type PageState =
  | ResolvedPage
  | { problem: 'not-found' | 'login-required' | 'gone' }
  | { type: 'app'; app: 'admin' | 'setup' };

/** Stato iniziale scritto dallo ShellRenderer in <script id="__INITIAL__"> (assente col dev server Vite). */
export interface InitialState {
  path: string;
  status: number;
  site: Schemas['Site'];
  page: PageState;
}

let consumed = false;

/**
 * Legge lo stato iniziale una sola volta: vale solo per il primo rendering, poi la SPA usa le API.
 */
export function readInitialState(): InitialState | null {
  if (consumed) {
    return null;
  }
  consumed = true;
  const element = document.getElementById('__INITIAL__');
  if (element?.textContent == null || element.textContent === '') {
    return null;
  }
  try {
    return JSON.parse(element.textContent) as InitialState;
  } catch {
    return null;
  }
}
