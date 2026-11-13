import {
  useId,
  type InputHTMLAttributes,
  type ReactNode,
  type TextareaHTMLAttributes,
} from 'react';
import styles from './Forms.module.css';

interface Common {
  label: string;
  error?: string | undefined;
}

/** Etichetta, controllo e messaggio di errore collegato (aria-describedby, aria-invalid). */
function FieldShell({ label, error, render }: Common & { render: (aria: AriaProps) => ReactNode }) {
  const id = useId();
  const errorId = `${id}-errore`;
  return (
    <div className={styles.field}>
      <label className={styles.label} htmlFor={id}>
        {label}
      </label>
      {render({
        id,
        className: styles.input,
        'aria-invalid': error !== undefined,
        'aria-describedby': error !== undefined ? errorId : undefined,
      })}
      {error !== undefined && (
        <span id={errorId} className={styles.error}>
          {error}
        </span>
      )}
    </div>
  );
}

interface AriaProps {
  id: string;
  className: string | undefined;
  'aria-invalid': boolean;
  'aria-describedby': string | undefined;
}

export function Field({ label, error, ...input }: Common & InputHTMLAttributes<HTMLInputElement>) {
  return (
    <FieldShell label={label} error={error} render={(aria) => <input {...input} {...aria} />} />
  );
}

export function TextAreaField({
  label,
  error,
  ...textarea
}: Common & TextareaHTMLAttributes<HTMLTextAreaElement>) {
  return (
    <FieldShell
      label={label}
      error={error}
      render={(aria) => <textarea {...textarea} {...aria} />}
    />
  );
}

/** Messaggi per campo di un errore 422 (ValidationProblem). */
export type FieldErrors = Record<string, string>;
