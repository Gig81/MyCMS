import { useState, type SubmitEvent } from 'react';
import { cx } from '../../shared/cx';
import { Link } from 'react-router';
import { ApiError, sendJson } from '../../shared/api';
import { useAuthActions } from '../data';
import { Field, type FieldErrors } from './Field';
import styles from './Forms.module.css';

function messageOf(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.code === 'too-many-requests') {
      return 'Troppi tentativi: riprova tra qualche minuto.';
    }
    return error.problem.detail ?? error.problem.title;
  }
  return 'Impossibile contattare il server: riprova.';
}

function fieldErrors(error: unknown): FieldErrors {
  return error instanceof ApiError && error.problem.errors !== undefined
    ? error.problem.errors
    : {};
}

interface LoginProps {
  compact?: boolean;
  onSuccess?: () => void;
}

/** Login dei registrati (P11, A1): username o email e password. */
export function LoginForm({ compact = false, onSuccess }: LoginProps) {
  const { login } = useAuthActions();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const submit = async (event: SubmitEvent) => {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await login(username, password);
      onSuccess?.();
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <form
      className={cx(styles.form, compact ? styles.compact : '')}
      onSubmit={(e) => void submit(e)}
      aria-label="Accedi"
    >
      {error !== null && (
        <p className={styles.alert} role="alert">
          {error}
        </p>
      )}
      <Field
        label="Username o email"
        name="username"
        autoComplete="username"
        required
        value={username}
        onChange={(e) => {
          setUsername(e.target.value);
        }}
      />
      <Field
        label="Password"
        name="password"
        type="password"
        autoComplete="current-password"
        required
        value={password}
        onChange={(e) => {
          setPassword(e.target.value);
        }}
      />
      <button className={styles.button} type="submit" disabled={busy}>
        {busy ? 'Accesso in corso…' : 'Accedi'}
      </button>
      {compact && <Link to="/accedi">Password dimenticata?</Link>}
    </form>
  );
}

/** Richiesta del link di reimpostazione (la risposta non rivela se l'email è registrata). */
export function ForgotPasswordForm() {
  const [email, setEmail] = useState('');
  const [done, setDone] = useState<string | null>(null);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [busy, setBusy] = useState(false);

  const submit = async (event: SubmitEvent) => {
    event.preventDefault();
    setBusy(true);
    try {
      const result = await sendJson<{ message: string }>('POST', '/api/auth/password/forgot', {
        email,
      });
      setDone(result.message);
      setErrors({});
    } catch (e) {
      setErrors({ email: fieldErrors(e).email ?? messageOf(e) });
    } finally {
      setBusy(false);
    }
  };

  if (done !== null) {
    return (
      <p className={styles.success} role="status">
        {done}
      </p>
    );
  }
  return (
    <form
      className={styles.form}
      onSubmit={(e) => void submit(e)}
      aria-label="Password dimenticata"
    >
      <Field
        label="Email dell'account"
        type="email"
        autoComplete="email"
        required
        value={email}
        error={errors.email}
        onChange={(e) => {
          setEmail(e.target.value);
        }}
      />
      <button className={styles.button} type="submit" disabled={busy}>
        Invia il link
      </button>
    </form>
  );
}

/** Nuova password con il token ricevuto via email (/accedi/reimposta?token=). */
export function ResetPasswordForm({ token }: { token: string }) {
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [errors, setErrors] = useState<FieldErrors>({});
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);

  const submit = async (event: SubmitEvent) => {
    event.preventDefault();
    if (password !== confirm) {
      setErrors({ confirm: 'Le due password non coincidono.' });
      return;
    }
    setBusy(true);
    try {
      await sendJson('POST', '/api/auth/password/reset', { token, password });
      setDone(true);
    } catch (e) {
      const fields = fieldErrors(e);
      setErrors(Object.keys(fields).length > 0 ? fields : { password: messageOf(e) });
    } finally {
      setBusy(false);
    }
  };

  if (done) {
    return (
      <p className={styles.success} role="status">
        Password reimpostata. <Link to="/accedi">Accedi</Link> con la nuova password.
      </p>
    );
  }
  return (
    <form className={styles.form} onSubmit={(e) => void submit(e)} aria-label="Nuova password">
      {errors.token !== undefined && (
        <p className={styles.alert} role="alert">
          {errors.token}
        </p>
      )}
      <Field
        label="Nuova password (almeno 12 caratteri)"
        type="password"
        autoComplete="new-password"
        required
        minLength={12}
        value={password}
        error={errors.password}
        onChange={(e) => {
          setPassword(e.target.value);
        }}
      />
      <Field
        label="Ripeti la password"
        type="password"
        autoComplete="new-password"
        required
        value={confirm}
        error={errors.confirm}
        onChange={(e) => {
          setConfirm(e.target.value);
        }}
      />
      <button className={styles.button} type="submit" disabled={busy}>
        Salva la password
      </button>
    </form>
  );
}

/** Cambio password obbligatorio al primo accesso (must_change_password). */
export function ChangePasswordForm() {
  const { refresh } = useAuthActions();
  const [current, setCurrent] = useState('');
  const [password, setPassword] = useState('');
  const [errors, setErrors] = useState<FieldErrors>({});
  const [busy, setBusy] = useState(false);

  const submit = async (event: SubmitEvent) => {
    event.preventDefault();
    setBusy(true);
    try {
      await sendJson('PUT', '/api/auth/password', {
        current_password: current,
        new_password: password,
      });
      await refresh();
    } catch (e) {
      const fields = fieldErrors(e);
      setErrors(Object.keys(fields).length > 0 ? fields : { current_password: messageOf(e) });
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className={styles.form} onSubmit={(e) => void submit(e)} aria-label="Cambio password">
      <p>Prima di continuare devi scegliere una nuova password.</p>
      <Field
        label="Password attuale"
        type="password"
        autoComplete="current-password"
        required
        value={current}
        error={errors.current_password}
        onChange={(e) => {
          setCurrent(e.target.value);
        }}
      />
      <Field
        label="Nuova password (almeno 12 caratteri)"
        type="password"
        autoComplete="new-password"
        required
        minLength={12}
        value={password}
        error={errors.new_password}
        onChange={(e) => {
          setPassword(e.target.value);
        }}
      />
      <button className={styles.button} type="submit" disabled={busy}>
        Cambia password
      </button>
    </form>
  );
}
