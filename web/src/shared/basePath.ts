/**
 * Prefisso URL dell'installazione ("" alla radice, "/Pubblica/CMS" in una sottocartella).
 * Lo inietta il backend nella shell (<meta name="mycms-base">); col dev server Vite manca e vale "".
 */
export function basePath(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="mycms-base"]')?.content ?? '';
}

/** Path dell'applicazione → URL sotto il prefisso: "/api/health" → "/Pubblica/CMS/api/health". */
export function withBase(path: string): string {
  return `${basePath()}/${path.replace(/^\/+/, '')}`;
}
