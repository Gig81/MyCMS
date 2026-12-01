/**
 * Client per l'API JSON del backend (/api/*). I tipi vengono da api-types.ts, generato da
 * api/openapi.yaml con `npm run api:types`: non modificarlo a mano.
 *
 * - Le richieste partono sotto il prefisso di installazione (withBase) con il cookie di sessione.
 * - I metodi non-GET inviano l'header X-CSRF-Token: il token si ottiene da /api/auth/csrf, viene
 *   aggiornato dalle risposte che ne contengono uno nuovo (login, cambio password) e, se il server lo
 *   rifiuta (sessione scaduta), viene richiesto di nuovo una volta.
 */

import type { components } from './api-types';
import { withBase } from './basePath';

export type Schemas = components['schemas'];
export type Health = Schemas['Health'];

/** Corpo di un errore application/problem+json (RFC 9457). */
export interface Problem {
  type: string;
  title: string;
  status: number;
  detail?: string;
  errors?: Record<string, string>;
}

export class ApiError extends Error {
  readonly status: number;
  readonly problem: Problem;

  constructor(problem: Problem) {
    super(problem.detail ?? problem.title);
    this.name = 'ApiError';
    this.status = problem.status;
    this.problem = problem;
  }

  /** Codice dopo "urn:mycms:problem:" (es. "login-required"). */
  get code(): string {
    return this.problem.type.replace(/^urn:mycms:problem:/, '');
  }
}

let csrfToken: string | null = null;

async function parse<T>(response: Response): Promise<T> {
  if (response.status === 204) {
    return undefined as T;
  }
  const isJson = (response.headers.get('Content-Type') ?? '').includes('json');
  const body: unknown = isJson ? await response.json() : null;
  if (!response.ok) {
    const problem =
      body !== null && typeof body === 'object' && 'type' in body
        ? (body as Problem)
        : { type: 'about:blank', title: response.statusText || 'Errore', status: response.status };
    throw new ApiError(problem);
  }
  if (
    body !== null &&
    typeof body === 'object' &&
    'csrf_token' in body &&
    typeof body.csrf_token === 'string'
  ) {
    csrfToken = body.csrf_token;
  }
  return body as T;
}

export async function getJson<T>(path: string, init?: RequestInit): Promise<T> {
  const headers = new Headers(init?.headers);
  headers.set('Accept', 'application/json');
  const response = await fetch(withBase(path), { ...init, headers, credentials: 'same-origin' });
  return parse<T>(response);
}

async function ensureCsrfToken(): Promise<string> {
  if (csrfToken === null) {
    const result = await getJson<Schemas['CsrfToken']>('/api/auth/csrf');
    csrfToken = result.csrf_token;
  }
  return csrfToken;
}

/**
 * POST JSON senza token CSRF, solo per gli endpoint pubblici esenti (POST /api/visits, §9.1): così il
 * visitatore anonimo non riceve una sessione.
 */
export async function postPublic<T>(path: string, body: unknown): Promise<T> {
  const response = await fetch(withBase(path), {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify(body),
  });
  return parse<T>(response);
}

/** POST/PUT/DELETE con corpo JSON e token CSRF. */
export async function sendJson<T>(
  method: 'POST' | 'PUT' | 'DELETE',
  path: string,
  body?: unknown,
  retry = true,
): Promise<T> {
  const token = await ensureCsrfToken();
  const headers = new Headers({ Accept: 'application/json', 'X-CSRF-Token': token });
  if (body !== undefined) {
    headers.set('Content-Type', 'application/json');
  }
  const response = await fetch(withBase(path), {
    method,
    headers,
    credentials: 'same-origin',
    body: body === undefined ? null : JSON.stringify(body),
  });
  try {
    return await parse<T>(response);
  } catch (error) {
    if (retry && error instanceof ApiError && error.code === 'csrf') {
      csrfToken = null;
      return sendJson<T>(method, path, body, false);
    }
    throw error;
  }
}

/** POST multipart/form-data (upload di un file per richiesta, M2) con token CSRF. */
export async function uploadForm<T>(path: string, form: FormData, retry = true): Promise<T> {
  const token = await ensureCsrfToken();
  const response = await fetch(withBase(path), {
    method: 'POST',
    headers: { Accept: 'application/json', 'X-CSRF-Token': token },
    credentials: 'same-origin',
    body: form,
  });
  try {
    return await parse<T>(response);
  } catch (error) {
    if (retry && error instanceof ApiError && error.code === 'csrf') {
      csrfToken = null;
      return uploadForm<T>(path, form, false);
    }
    throw error;
  }
}

/** Dopo login e logout il token cambia: si richiede di nuovo alla prossima scrittura. */
export function resetCsrfToken(): void {
  csrfToken = null;
}

export function getHealth(): Promise<Health> {
  return getJson<Health>('/api/health');
}
