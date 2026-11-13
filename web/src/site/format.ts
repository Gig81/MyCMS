/** Date nel fuso del sito (§2: DB in UTC, visualizzazione in Europe/Rome). */
const dateFormat = new Intl.DateTimeFormat('it-IT', { dateStyle: 'long', timeZone: 'Europe/Rome' });
const plainDateFormat = new Intl.DateTimeFormat('it-IT', { dateStyle: 'long', timeZone: 'UTC' });

export function formatDate(iso: string | null | undefined): string {
  return iso == null ? '' : dateFormat.format(new Date(iso));
}

/** Data senza ora ("2026-08-15", es. data di un album). */
export function formatPlainDate(date: string | null | undefined): string {
  return date == null ? '' : plainDateFormat.format(new Date(`${date}T00:00:00Z`));
}

export function isExternal(url: string): boolean {
  return /^https?:\/\//i.test(url);
}
