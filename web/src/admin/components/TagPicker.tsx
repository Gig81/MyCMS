import { useId, useState, type KeyboardEvent } from 'react';
import type { Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import { Button, useApi, useDebounced } from '../ui';

export type TagRef = number | string;

interface Props {
  /** Tag scelti: id di tag esistenti o titoli di tag nuovi (creati al salvataggio, A5). */
  value: { ref: TagRef; title: string }[];
  onChange: (value: { ref: TagRef; title: string }[]) => void;
  error?: string | undefined;
}

/** Tag con autocomplete e creazione al volo (A5). */
export function TagPicker({ value, onChange, error }: Props) {
  const id = useId();
  const [text, setText] = useState('');
  const query = useDebounced(text.trim(), 200);
  const suggestions = useApi<{ data: Schemas['AdminTag'][] }>(
    ['tags', 'suggest', query],
    query.length >= 1 ? `/api/admin/tags?per_page=10&q=${encodeURIComponent(query)}` : null,
  );

  const add = (title: string) => {
    const clean = title.trim();
    if (clean === '' || value.some((t) => t.title.toLowerCase() === clean.toLowerCase())) {
      setText('');
      return;
    }
    const existing = suggestions.data?.data.find(
      (t) => t.title.toLowerCase() === clean.toLowerCase(),
    );
    onChange([
      ...value,
      existing === undefined
        ? { ref: clean, title: clean }
        : { ref: existing.id, title: existing.title },
    ]);
    setText('');
  };
  const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'Enter' || event.key === ',') {
      event.preventDefault();
      add(text);
    }
  };

  return (
    <div className={styles.field}>
      <label htmlFor={id}>
        <span>Tag</span>
      </label>
      <ul
        className={styles.row}
        aria-label="Tag scelti"
        style={{ listStyle: 'none', margin: 0, padding: 0 }}
      >
        {value.map((tag) => (
          <li key={String(tag.ref)}>
            <Button
              onClick={() => {
                onChange(value.filter((t) => t !== tag));
              }}
            >
              {tag.title} <span aria-hidden="true">×</span>
              <span className="visually-hidden"> (rimuovi)</span>
            </Button>
          </li>
        ))}
      </ul>
      <input
        id={id}
        className={styles.input}
        list={`${id}-suggerimenti`}
        value={text}
        placeholder="Scrivi e premi Invio"
        onChange={(e) => {
          setText(e.target.value);
        }}
        onKeyDown={onKeyDown}
        onBlur={() => {
          if (text.trim() !== '') add(text);
        }}
      />
      <datalist id={`${id}-suggerimenti`}>
        {suggestions.data?.data.map((tag) => (
          <option key={tag.id} value={tag.title} />
        ))}
      </datalist>
      <span className={styles.hint}>I tag nuovi vengono creati al salvataggio.</span>
      {error !== undefined && <span className={styles.fieldError}>{error}</span>}
    </div>
  );
}
