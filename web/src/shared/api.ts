/**
 * Client minimo per l'API JSON del backend (/api/*). I tipi vengono da api-types.ts, generato da
 * api/openapi.yaml con `npm run api:types`: non modificarlo a mano.
 */

import type { components } from './api-types';
import { withBase } from './basePath';

export type Schemas = components['schemas'];
export type Health = Schemas['Health'];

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
