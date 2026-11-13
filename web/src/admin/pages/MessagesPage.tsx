import { useState } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import { cx } from '../../shared/cx';
import styles from '../admin.module.css';
import {
  Button,
  ConfirmButton,
  Notice,
  PageHeader,
  Pager,
  STATUS_LABELS,
  errorMessage,
  formatDateTime,
  useAction,
  useApi,
} from '../ui';

type Message = Schemas['ContactMessage'];
type Status = Schemas['ContactMessageStatus'];

function MessageDetail({
  message,
  onChanged,
}: {
  message: Message;
  onChanged: (text: string, kind?: 'ok' | 'error') => void;
}) {
  const update = useAction(
    (status: Status) =>
      sendJson('PUT', `/api/admin/contact-messages/${String(message.id)}`, { status }),
    ['contact-messages'],
  );
  const remove = useAction(
    () => sendJson('DELETE', `/api/admin/contact-messages/${String(message.id)}`),
    ['contact-messages'],
  );
  const resend = useAction(
    () => sendJson('POST', `/api/admin/contact-messages/${String(message.id)}/resend`),
    ['contact-messages'],
  );
  const setStatus = (status: Status) => {
    update.mutate(status, {
      onSuccess: () => {
        onChanged(`Messaggio segnato come «${STATUS_LABELS[status] ?? status}».`);
      },
    });
  };
  return (
    <article className={styles.card} aria-label={`Messaggio di ${message.name}`}>
      <h2>{message.subject}</h2>
      <p>
        <strong>{message.name}</strong> · <a href={`mailto:${message.email}`}>{message.email}</a>
        <br />
        <span className={styles.muted}>
          {formatDateTime(message.created_at)} · IP {message.ip} · {STATUS_LABELS[message.status]}
          {!message.mail_sent && ' · email non inviata'}
        </span>
      </p>
      <p style={{ whiteSpace: 'pre-wrap' }}>{message.message}</p>
      <div className={styles.row}>
        {message.status !== 'read' && (
          <Button
            onClick={() => {
              setStatus('read');
            }}
          >
            Segna come letto
          </Button>
        )}
        {message.status !== 'archived' && (
          <Button
            onClick={() => {
              setStatus('archived');
            }}
          >
            Archivia
          </Button>
        )}
        {message.status !== 'spam' ? (
          <Button
            onClick={() => {
              setStatus('spam');
            }}
          >
            Spam
          </Button>
        ) : (
          <Button
            onClick={() => {
              setStatus('new');
            }}
          >
            Non è spam
          </Button>
        )}
        {!message.mail_sent && (
          <Button
            onClick={() => {
              resend.mutate(undefined, {
                onSuccess: () => {
                  onChanged('Email inviata.');
                },
                onError: (e) => {
                  onChanged(errorMessage(e), 'error');
                },
              });
            }}
          >
            Reinvia l'email
          </Button>
        )}
        <ConfirmButton
          label="Elimina"
          question="Eliminare il messaggio?"
          onConfirm={() => {
            remove.mutate(undefined, {
              onSuccess: () => {
                onChanged('Messaggio eliminato.');
              },
            });
          }}
        />
      </div>
    </article>
  );
}

/** Messaggi del form dei contatti (A16). */
export function MessagesPage() {
  const [status, setStatus] = useState<Status | ''>('');
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<number | null>(null);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const list = useApi<{ data: Message[]; meta: Schemas['PageMeta'] & { new: number } }>(
    ['contact-messages', status, page],
    `/api/admin/contact-messages?page=${String(page)}${status === '' ? '' : `&status=${status}`}`,
  );
  const current = list.data?.data.find((m) => m.id === selected);
  return (
    <>
      <PageHeader title="Messaggi" />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <div className={styles.tabs} role="tablist">
        {(['', 'new', 'read', 'archived', 'spam'] as const).map((s) => (
          <button
            key={s}
            type="button"
            role="tab"
            aria-selected={status === s}
            className={cx(styles.tab, status === s && styles.tabActive)}
            onClick={() => {
              setStatus(s);
              setPage(1);
              setSelected(null);
            }}
          >
            {s === '' ? 'Tutti (tranne spam)' : STATUS_LABELS[s]}
            {s === 'new' &&
              list.data !== undefined &&
              list.data.meta.new > 0 &&
              ` (${String(list.data.meta.new)})`}
          </button>
        ))}
      </div>
      <div
        className={styles.cards}
        style={{ gridTemplateColumns: 'minmax(0, 1fr) minmax(0, 1.4fr)', alignItems: 'start' }}
      >
        <div>
          {list.data?.data.length === 0 && <p>Nessun messaggio.</p>}
          <ul className={styles.photoList}>
            {list.data?.data.map((m) => (
              <li key={m.id}>
                <button
                  type="button"
                  className={cx(styles.mediaItem, m.id === selected && styles.selected)}
                  aria-pressed={m.id === selected}
                  onClick={() => {
                    setSelected(m.id);
                  }}
                >
                  <strong>{m.status === 'new' ? `● ${m.subject}` : m.subject}</strong>
                  <span>
                    {m.name} · {formatDateTime(m.created_at)}
                  </span>
                  {!m.mail_sent && <span className={styles.warning}>Email non inviata</span>}
                </button>
              </li>
            ))}
          </ul>
          {list.data !== undefined && (
            <Pager
              page={page}
              perPage={list.data.meta.per_page}
              total={list.data.meta.total}
              onChange={setPage}
            />
          )}
        </div>
        {current !== undefined ? (
          <MessageDetail
            key={current.id}
            message={current}
            onChanged={(text, kind = 'ok') => {
              setNotice({ kind, text });
            }}
          />
        ) : (
          <p className={styles.muted}>Seleziona un messaggio.</p>
        )}
      </div>
    </>
  );
}
