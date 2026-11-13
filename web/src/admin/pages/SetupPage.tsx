import { useQuery } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { ApiError, getJson, type Problem } from '../../shared/api';
import { basePath, withBase } from '../../shared/basePath';
import styles from '../admin.module.css';
import { TextInput } from '../fields';
import { Button, Notice, errorMessage, fieldErrors } from '../ui';

/**
 * Setup del primo admin (S2): disponibile solo con SETUP_TOKEN impostato e nessun admin; su un DB
 * vuoto applica prima le migrazioni. Dopo la creazione risponde 404 per sempre.
 */
export function SetupPage() {
  const available = useQuery({
    queryKey: ['setup'],
    queryFn: async () => {
      try {
        await getJson('/api/setup');
        return true;
      } catch (error) {
        if (error instanceof ApiError && error.status === 404) return false;
        throw error;
      }
    },
    retry: false,
  });
  const [form, setForm] = useState({
    setup_token: '',
    username: '',
    email: '',
    display_name: '',
    password: '',
  });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);

  const submit = async (event: SubmitEvent) => {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      // Senza token CSRF: su un DB vuoto le sessioni non esistono ancora (unica eccezione, §7).
      const response = await fetch(withBase('/api/setup'), {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(form),
      });
      if (!response.ok) {
        throw new ApiError((await response.json()) as Problem);
      }
      setDone(true);
    } catch (e) {
      setErrors(fieldErrors(e));
      setError(errorMessage(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <main className={styles.loginBox}>
      <h1>Configurazione iniziale</h1>
      {available.isPending && <p role="status">Verifica…</p>}
      {available.isError && <Notice kind="error">{errorMessage(available.error)}</Notice>}
      {available.data === false && !done && (
        <p>
          La configurazione iniziale non è disponibile: esiste già un amministratore oppure
          SETUP_TOKEN non è impostato nel file .env.
        </p>
      )}
      {done && (
        <Notice>
          Amministratore creato. <a href={`${basePath()}/admin`}>Accedi al pannello</a> e togli
          SETUP_TOKEN dal file .env.
        </Notice>
      )}
      {available.data === true && !done && (
        <form
          className={styles.form}
          onSubmit={(e) => void submit(e)}
          aria-label="Primo amministratore"
        >
          {error !== null && <Notice kind="error">{error}</Notice>}
          <TextInput
            label="Token di configurazione (SETUP_TOKEN)"
            type="password"
            required
            value={form.setup_token}
            onChange={(setup_token) => {
              setForm({ ...form, setup_token });
            }}
            error={errors.setup_token}
          />
          <TextInput
            label="Username"
            required
            autoComplete="username"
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
          />
          <TextInput
            label="Password (almeno 12 caratteri)"
            type="password"
            required
            autoComplete="new-password"
            value={form.password}
            onChange={(password) => {
              setForm({ ...form, password });
            }}
            error={errors.password}
          />
          <Button type="submit" variant="primary" disabled={busy}>
            Crea l'amministratore
          </Button>
        </form>
      )}
    </main>
  );
}
