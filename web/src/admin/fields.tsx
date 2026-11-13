import { useId, type ReactNode } from 'react';
import styles from './admin.module.css';

interface Base {
  label: string;
  error?: string | undefined;
  hint?: ReactNode;
}

function Wrapper({ id, label, error, hint, children }: Base & { id: string; children: ReactNode }) {
  return (
    <div className={styles.field}>
      <label htmlFor={id}>
        <span>{label}</span>
      </label>
      {children}
      {hint !== undefined && <span className={styles.hint}>{hint}</span>}
      {error !== undefined && (
        <span id={`${id}-errore`} className={styles.fieldError}>
          {error}
        </span>
      )}
    </div>
  );
}

function aria(id: string, error: string | undefined) {
  return {
    id,
    'aria-invalid': error !== undefined,
    'aria-describedby': error !== undefined ? `${id}-errore` : undefined,
  };
}

export function TextInput({
  label,
  error,
  hint,
  value,
  onChange,
  ...props
}: Base & { value: string; onChange: (value: string) => void } & Omit<
    React.InputHTMLAttributes<HTMLInputElement>,
    'value' | 'onChange'
  >) {
  const id = useId();
  return (
    <Wrapper id={id} label={label} error={error} hint={hint}>
      <input
        {...props}
        {...aria(id, error)}
        className={styles.input}
        value={value}
        onChange={(e) => {
          onChange(e.target.value);
        }}
      />
    </Wrapper>
  );
}

export function TextArea({
  label,
  error,
  hint,
  value,
  onChange,
  rows = 4,
}: Base & { value: string; onChange: (value: string) => void; rows?: number }) {
  const id = useId();
  return (
    <Wrapper id={id} label={label} error={error} hint={hint}>
      <textarea
        {...aria(id, error)}
        className={styles.textarea}
        rows={rows}
        value={value}
        onChange={(e) => {
          onChange(e.target.value);
        }}
      />
    </Wrapper>
  );
}

export function Select<T extends string>({
  label,
  error,
  hint,
  value,
  onChange,
  options,
}: Base & { value: T; onChange: (value: T) => void; options: { value: T; label: string }[] }) {
  const id = useId();
  return (
    <Wrapper id={id} label={label} error={error} hint={hint}>
      <select
        {...aria(id, error)}
        className={styles.select}
        value={value}
        onChange={(e) => {
          onChange(e.target.value as T);
        }}
      >
        {options.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>
    </Wrapper>
  );
}

export function Checkbox({
  label,
  checked,
  onChange,
}: {
  label: string;
  checked: boolean;
  onChange: (value: boolean) => void;
}) {
  return (
    <label className={styles.check}>
      <input
        type="checkbox"
        checked={checked}
        onChange={(e) => {
          onChange(e.target.checked);
        }}
      />
      {label}
    </label>
  );
}
