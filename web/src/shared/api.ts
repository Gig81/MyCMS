/** Client minimo per l'API JSON del backend (/api/*). In F2 i tipi verranno generati da api/openapi.yaml. */

import { withBase } from './basePath';

export interface Health {
  status: 'ok' | 'error';
  checks: { database: 'ok' | 'error' | 'skipped' };
}

export async function getJson<T>(path: string, init?: RequestInit): Promise<T> {
  const headers = new Headers(init?.headers);
  headers.set('Accept', 'application/json');
  const response = await fetch(withBase(path), { ...init, headers, credentials: 'same-origin' });
  if (!response.ok) {
    throw new Error(`${path}: HTTP ${String(response.status)}`);
  }
  return (await response.json()) as T;
}

export function getHealth(): Promise<Health> {
  return getJson<Health>('/api/health');
}
