import { useMutation, useQuery, useQueryClient, type QueryKey } from '@tanstack/react-query';
import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { ApiError, getJson } from '../shared/api';
import { cx } from '../shared/cx';
import styles from './admin.module.css';
import { LEAVE_QUESTION } from './unsaved';

/** Messaggio leggibile da un errore dell'API (problem+json). */
export function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    const fields = error.problem.errors;
    if (fields !== undefined && Object.keys(fields).length > 0) {
      return Object.values(fields).join(' ');
    }
    return error.problem.detail ?? error.problem.title;
  }
  return error instanceof Error ? error.message : 'Operazione non riuscita.';
}

/** Errori per campo di un 422. */
export function fieldErrors(error: unknown): Record<string, string> {
  return error instanceof ApiError && error.problem.errors !== undefined
    ? error.problem.errors
    : {};
}

export function useApi<T>(key: QueryKey, path: string | null) {
  return useQuery({
    queryKey: key,
    queryFn: () => getJson<T>(path ?? ''),
    enabled: path !== null,
  });
}

/**
 * Azione che modifica i dati: al termine invalida le query indicate (prefissi delle chiavi) e
 * mostra l'esito.
 */
export function useAction<TArgs, TResult>(
  run: (args: TArgs) => Promise<TResult>,
  invalidate: string[] = [],
) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: run,
    onSuccess: async () => {
      await Promise.all(invalidate.map((key) => client.invalidateQueries({ queryKey: [key] })));
    },
  });
}

export function Button({
  children,
  variant = 'secondary',
  ...props
}: React.ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: 'primary' | 'secondary' | 'danger' | 'link';
}) {
  return (
    <button
      type="button"
      {...props}
      className={cx(styles.button, styles[variant], props.className)}
    >
      {children}
    </button>
  );
}

/** Esito di un'azione, annunciato ai lettori di schermo. */
export function Notice({ kind = 'ok', children }: { kind?: 'ok' | 'error'; children: ReactNode }) {
  return (
    <p
      className={cx(styles.notice, kind === 'error' ? styles.noticeError : styles.noticeOk)}
      role={kind === 'error' ? 'alert' : 'status'}
    >
      {children}
    </p>
  );
}

export function PageHeader({ title, actions }: { title: string; actions?: ReactNode }) {
  return (
    <div className={styles.pageHeader}>
      <h1>{title}</h1>
      {actions !== undefined && <div className={styles.actions}>{actions}</div>}
    </div>
  );
}

/**
 * Finestra modale: <dialog> con showModal(), quindi focus trattenuto e resto della pagina inerte.
 * Alla chiusura il focus torna all'elemento che l'ha aperta. Con `dirty` chiede conferma.
 */
export function Modal({
  title,
  onClose,
  children,
  wide = false,
  dirty = false,
}: {
  title: string;
  onClose: () => void;
  children: ReactNode;
  wide?: boolean;
  dirty?: boolean;
}) {
  const titleId = useId();
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    const dialog = ref.current;
    if (dialog === null) return;
    const opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    // jsdom non implementa showModal().
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
    dialog.querySelector<HTMLElement>('input, textarea, select, button')?.focus();
    return () => {
      if (typeof dialog.close === 'function') dialog.close();
      opener?.focus();
    };
  }, []);
  const requestClose = () => {
    if (!dirty || window.confirm(LEAVE_QUESTION)) onClose();
  };
  return (
    <dialog
      ref={ref}
      className={cx(styles.modal, wide && styles.modalWide)}
      aria-labelledby={titleId}
      // Esc: si intercetta il tasto (e l'evento cancel) per poter chiedere conferma. Le finestre
      // annidate non devono chiudere anche quella che le contiene.
      onKeyDown={(event) => {
        if (event.key !== 'Escape') return;
        event.preventDefault();
        event.stopPropagation();
        requestClose();
      }}
      onCancel={(event) => {
        if (event.target !== event.currentTarget) return;
        event.preventDefault();
        requestClose();
      }}
      // Il browser può chiudere comunque (Esc ripetuto): lo stato di React deve seguirlo.
      onClose={(event) => {
        if (event.target === event.currentTarget && !event.currentTarget.open) onClose();
      }}
    >
      <div className={styles.modalHeader}>
        <h2 id={titleId}>{title}</h2>
        <Button variant="link" onClick={requestClose}>
          Chiudi
        </Button>
      </div>
      {children}
    </dialog>
  );
}

/** Pulsante che chiede conferma prima di un'azione distruttiva. */
export function ConfirmButton({
  label,
  question,
  onConfirm,
  disabled,
}: {
  label: string;
  question: string;
  onConfirm: () => void;
  disabled?: boolean;
}) {
  return (
    <Button
      variant="danger"
      disabled={disabled}
      onClick={() => {
        if (window.confirm(question)) onConfirm();
      }}
    >
      {label}
    </Button>
  );
}

export function Pager({
  page,
  perPage,
  total,
  onChange,
}: {
  page: number;
  perPage: number;
  total: number;
  onChange: (page: number) => void;
}) {
  const pages = Math.max(1, Math.ceil(total / perPage));
  if (pages <= 1) {
    return <p className={styles.muted}>{total} elementi</p>;
  }
  return (
    <nav className={styles.pager} aria-label="Pagine">
      <Button
        disabled={page <= 1}
        onClick={() => {
          onChange(page - 1);
        }}
      >
        ‹ Precedente
      </Button>
      <span>
        Pagina {page} di {pages} · {total} elementi
      </span>
      <Button
        disabled={page >= pages}
        onClick={() => {
          onChange(page + 1);
        }}
      >
        Successiva ›
      </Button>
    </nav>
  );
}

/** Ricerca con ritardo (per i filtri testuali degli elenchi). */
export function useDebounced<T>(value: T, delay = 300): T {
  const [current, setCurrent] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => {
      setCurrent(value);
    }, delay);
    return () => {
      clearTimeout(timer);
    };
  }, [value, delay]);
  return current;
}

export function formatDateTime(iso: string | null | undefined): string {
  return iso == null
    ? '—'
    : new Intl.DateTimeFormat('it-IT', {
        dateStyle: 'short',
        timeStyle: 'short',
        timeZone: 'Europe/Rome',
      }).format(new Date(iso));
}

export const STATUS_LABELS: Record<string, string> = {
  draft: 'Bozza',
  published: 'Pubblicato',
  trashed: 'Cestino',
  public: 'Pubblico',
  registered: 'Registrati',
  new: 'Nuovo',
  read: 'Letto',
  archived: 'Archiviato',
  spam: 'Spam',
};
