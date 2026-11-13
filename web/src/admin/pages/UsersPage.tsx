import { useState, type SubmitEvent } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import { Checkbox, Select, TextInput } from '../fields';
import {
  Button,
  ConfirmButton,
  Modal,
  Notice,
  PageHeader,
  Pager,
  errorMessage,
  fieldErrors,
  formatDateTime,
  useAction,
  useApi,
  useDebounced,
} from '../ui';

type User = Schemas['User'];

interface Draft {
  id: number | null;
  username: string;
  email: string;
  display_name: string;
  role: Schemas['Role'];
  is_blocked: boolean;
  must_change_password: boolean;
  password: string;
}

function UserForm({
  draft,
  onClose,
  onSaved,
}: {
  draft: Draft;
  onClose: () => void;
  onSaved: (text: string) => void;
}) {
  const [form, setForm] = useState(draft);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const save = useAction(
    (payload: Record<string, unknown>) =>
      form.id === null
        ? sendJson('POST', '/api/admin/users', payload)
        : sendJson('PUT', `/api/admin/users/${String(form.id)}`, payload),
    ['users'],
  );
  const submit = (event: SubmitEvent) => {
    event.preventDefault();
    const payload: Record<string, unknown> = { ...form };
    delete payload.id;
    if (form.password === '') delete payload.password;
    save.mutate(payload, {
      onSuccess: () => {
        onSaved(`Utente «${form.username}» salvato.`);
      },
      onError: (e) => {
        setErrors(fieldErrors(e));
        setError(errorMessage(e));
      },
    });
  };
  return (
    <Modal title={form.id === null ? 'Nuovo utente' : 'Modifica utente'} onClose={onClose}>
      <form className={styles.form} onSubmit={submit} aria-label="Utente">
        {error !== null && <Notice kind="error">{error}</Notice>}
        <TextInput
          label="Username"
          required
          autoComplete="off"
          value={form.username}
          onChange={(username) => {
            setForm({ ...form, username });
          }}
          error={errors.username}
        />
        <TextInput
          label="Email"
          type="email"
          required
          value={form.email}
          onChange={(email) => {
            setForm({ ...form, email });
          }}
          error={errors.email}
        />
        <TextInput
          label="Nome visualizzato"
          value={form.display_name}
          onChange={(display_name) => {
            setForm({ ...form, display_name });
          }}
          error={errors.display_name}
        />
        <Select
          label="Ruolo"
          value={form.role}
          onChange={(role) => {
            setForm({ ...form, role });
          }}
          options={[
            { value: 'registered', label: 'Registrato' },
            { value: 'admin', label: 'Amministratore' },
          ]}
          error={errors.role}
        />
        <TextInput
          label={form.id === null ? 'Password' : 'Nuova password'}
          type="password"
          autoComplete="new-password"
          required={form.id === null}
          value={form.password}
          onChange={(password) => {
            setForm({ ...form, password });
          }}
          error={errors.password}
          hint={form.id === null ? 'Almeno 12 caratteri.' : 'Vuota = invariata.'}
        />
        <Checkbox
          label="Deve cambiare la password al prossimo accesso"
          checked={form.must_change_password}
          onChange={(must_change_password) => {
            setForm({ ...form, must_change_password });
          }}
        />
        <Checkbox
          label="Bloccato"
          checked={form.is_blocked}
          onChange={(is_blocked) => {
            setForm({ ...form, is_blocked });
          }}
        />
        <Button type="submit" variant="primary" disabled={save.isPending}>
          Salva
        </Button>
      </form>
    </Modal>
  );
}

/** Utenti (A12). Le regole su se stessi e sull'ultimo admin le applica il server (409). */
export function UsersPage({ currentUserId }: { currentUserId: number }) {
  const [q, setQ] = useState('');
  const [page, setPage] = useState(1);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const query = useDebounced(q);
  const list = useApi<{ data: User[]; meta: Schemas['PageMeta'] }>(
    ['users', query, page],
    `/api/admin/users?page=${String(page)}&q=${encodeURIComponent(query)}`,
  );
  const remove = useAction(
    (id: number) => sendJson('DELETE', `/api/admin/users/${String(id)}`),
    ['users'],
  );
  const edit = (u: User | null) => {
    setDraft(
      u === null
        ? {
            id: null,
            username: '',
            email: '',
            display_name: '',
            role: 'registered',
            is_blocked: false,
            must_change_password: true,
            password: '',
          }
        : {
            id: u.id,
            username: u.username,
            email: u.email,
            display_name: u.display_name,
            role: u.role,
            is_blocked: u.is_blocked,
            must_change_password: u.must_change_password,
            password: '',
          },
    );
  };
  return (
    <>
      <PageHeader
        title="Utenti"
        actions={
          <Button
            variant="primary"
            onClick={() => {
              edit(null);
            }}
          >
            Nuovo utente
          </Button>
        }
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <div className={styles.toolbar}>
        <input
          className={styles.input}
          style={{ maxWidth: '20rem' }}
          type="search"
          aria-label="Cerca utenti"
          placeholder="Cerca"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
        />
      </div>
      {list.data !== undefined && (
        <>
          <table className={styles.table}>
            <thead>
              <tr>
                <th scope="col">Utente</th>
                <th scope="col">Ruolo</th>
                <th scope="col">Ultimo accesso</th>
                <th scope="col">Azioni</th>
              </tr>
            </thead>
            <tbody>
              {list.data.data.map((u) => (
                <tr key={u.id}>
                  <td>
                    <strong>{u.username}</strong> · {u.display_name}
                    <br />
                    <span className={styles.muted}>{u.email}</span>
                    {u.is_blocked && <span className={styles.warning}> · bloccato</span>}
                  </td>
                  <td>{u.role === 'admin' ? 'Amministratore' : 'Registrato'}</td>
                  <td>{formatDateTime(u.last_login_at)}</td>
                  <td>
                    <div className={styles.row}>
                      <Button
                        onClick={() => {
                          edit(u);
                        }}
                      >
                        Modifica
                      </Button>
                      {u.id !== currentUserId && (
                        <ConfirmButton
                          label="Elimina"
                          question={`Eliminare l'utente «${u.username}»?`}
                          onConfirm={() => {
                            remove.mutate(u.id, {
                              onSuccess: () => {
                                setNotice({
                                  kind: 'ok',
                                  text: `Utente «${u.username}» eliminato.`,
                                });
                              },
                              onError: (e) => {
                                setNotice({ kind: 'error', text: errorMessage(e) });
                              },
                            });
                          }}
                        />
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <Pager
            page={page}
            perPage={list.data.meta.per_page}
            total={list.data.meta.total}
            onChange={setPage}
          />
        </>
      )}
      {draft !== null && (
        <UserForm
          draft={draft}
          onClose={() => {
            setDraft(null);
          }}
          onSaved={(text) => {
            setDraft(null);
            setNotice({ kind: 'ok', text });
          }}
        />
      )}
    </>
  );
}
