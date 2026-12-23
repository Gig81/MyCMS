/** Bozza locale di un articolo (localStorage): si recupera dopo una chiusura o una sessione scaduta. */
export interface Draft<T> {
  savedAt: string;
  form: T;
}

const PREFIX = 'mycms-draft-article-';
const key = (id: string) => `${PREFIX}${id}`;

/** Elimina tutte le bozze locali (al logout). */
export function clearDrafts(): void {
  try {
    for (const name of Object.keys(localStorage)) {
      if (name.startsWith(PREFIX)) localStorage.removeItem(name);
    }
  } catch {
    // Archiviazione non disponibile: non c'è niente da eliminare.
  }
}

export function readDraft<T>(id: string): Draft<T> | null {
  try {
    const draft = JSON.parse(localStorage.getItem(key(id)) ?? 'null') as Draft<T> | null;
    return typeof draft?.form === 'object' && typeof draft.savedAt === 'string' ? draft : null;
  } catch {
    return null;
  }
}

export function writeDraft(id: string, form: unknown): void {
  try {
    localStorage.setItem(key(id), JSON.stringify({ savedAt: new Date().toISOString(), form }));
  } catch {
    // Archiviazione piena o non disponibile: resta l'avviso di modifiche non salvate.
  }
}

export function removeDraft(id: string): void {
  try {
    localStorage.removeItem(key(id));
  } catch {
    // Come sopra.
  }
}
