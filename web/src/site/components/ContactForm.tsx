import { useEffect, useState, type SubmitEvent } from 'react';
import { ApiError, getJson, sendJson } from '../../shared/api';
import { Field, TextAreaField, type FieldErrors } from './Field';
import styles from './Forms.module.css';
import { RichHtml } from './RichHtml';

interface Values {
  name: string;
  email: string;
  subject: string;
  message: string;
  privacy: boolean;
  website: string;
}

const EMPTY: Values = {
  name: '',
  email: '',
  subject: '',
  message: '',
  privacy: false,
  website: '',
};

/**
 * Form dei contatti (P15, P16): validazione lato client e server, consenso privacy obbligatorio,
 * timestamp firmato e campo honeypot per l'anti-spam, esito annunciato ai lettori di schermo.
 */
export function ContactForm({ privacyHtml }: { privacyHtml: string }) {
  const [values, setValues] = useState<Values>(EMPTY);
  const [token, setToken] = useState('');
  const [errors, setErrors] = useState<FieldErrors>({});
  const [result, setResult] = useState<{ ok: boolean; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const loadToken = () => {
    getJson<{ form_token: string }>('/api/contact/form-token')
      .then((r) => {
        setToken(r.form_token);
      })
      .catch(() => {
        setToken('');
      });
  };
  useEffect(loadToken, []);

  const set = (field: keyof Values) => (event: { target: { value: string } }) => {
    setValues((v) => ({ ...v, [field]: event.target.value }));
  };

  const validate = (): FieldErrors => {
    const found: FieldErrors = {};
    if (values.name.trim() === '') found.name = 'Indica il tuo nome.';
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email.trim()))
      found.email = 'Indica un indirizzo email valido.';
    if (values.subject.trim() === '') found.subject = "Indica l'oggetto.";
    if (values.message.trim() === '') found.message = 'Scrivi il messaggio.';
    else if (values.message.length > 5000) found.message = 'Al massimo 5000 caratteri.';
    if (!values.privacy)
      found.privacy = "Per inviare il messaggio devi accettare l'informativa sulla privacy.";
    return found;
  };

  const submit = async (event: SubmitEvent) => {
    event.preventDefault();
    const found = validate();
    setErrors(found);
    setResult(null);
    if (Object.keys(found).length > 0) {
      return;
    }
    setBusy(true);
    try {
      const response = await sendJson<{ message: string }>('POST', '/api/contact', {
        ...values,
        form_token: token,
      });
      setResult({ ok: true, text: response.message });
      setValues(EMPTY);
      loadToken();
    } catch (e) {
      if (e instanceof ApiError && e.problem.errors !== undefined) {
        setErrors(e.problem.errors);
      } else {
        setResult({ ok: false, text: 'Invio non riuscito: riprova tra qualche minuto.' });
      }
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className={styles.form} onSubmit={(e) => void submit(e)} noValidate aria-label="Scrivimi">
      <div role="status" aria-live="polite">
        {result !== null && (
          <p className={result.ok ? styles.success : styles.alert}>{result.text}</p>
        )}
      </div>
      <Field
        label="Nome"
        name="name"
        autoComplete="name"
        required
        maxLength={200}
        value={values.name}
        error={errors.name}
        onChange={set('name')}
      />
      <Field
        label="Email"
        name="email"
        type="email"
        autoComplete="email"
        required
        maxLength={190}
        value={values.email}
        error={errors.email}
        onChange={set('email')}
      />
      <Field
        label="Oggetto"
        name="subject"
        required
        maxLength={300}
        value={values.subject}
        error={errors.subject}
        onChange={set('subject')}
      />
      <TextAreaField
        label="Messaggio"
        name="message"
        required
        maxLength={5000}
        value={values.message}
        error={errors.message}
        onChange={set('message')}
      />
      <div className={styles.honeypot} aria-hidden="true">
        <label htmlFor="contatti-sito">Lascia vuoto questo campo</label>
        <input
          id="contatti-sito"
          name="website"
          tabIndex={-1}
          autoComplete="off"
          value={values.website}
          onChange={set('website')}
        />
      </div>
      <div className={styles.field}>
        <label className={styles.checkbox}>
          <input
            type="checkbox"
            name="privacy"
            checked={values.privacy}
            aria-invalid={errors.privacy !== undefined}
            aria-describedby={errors.privacy !== undefined ? 'contatti-privacy-errore' : undefined}
            onChange={(e) => {
              setValues((v) => ({ ...v, privacy: e.target.checked }));
            }}
          />
          <span>
            Ho letto l&apos;informativa sulla privacy e acconsento al trattamento dei dati.
          </span>
        </label>
        {privacyHtml !== '' && <RichHtml html={privacyHtml} className="prose" />}
        {errors.privacy !== undefined && (
          <span id="contatti-privacy-errore" className={styles.error}>
            {errors.privacy}
          </span>
        )}
      </div>
      <button className={styles.button} type="submit" disabled={busy}>
        {busy ? 'Invio in corso…' : 'Invia'}
      </button>
    </form>
  );
}
