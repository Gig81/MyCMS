import { useState } from 'react';
import { applyTheme, readTheme, type Theme } from '../../shared/theme';
import styles from './Layout.module.css';

/** Tema Automatico/Chiaro/Scuro, ricordato nel browser. */
export function ThemeSelector() {
  const [theme, setTheme] = useState<Theme>(readTheme);
  return (
    <label className={styles.theme}>
      Tema
      <select
        className={styles.themeSelect}
        value={theme}
        onChange={(e) => {
          const next = e.target.value as Theme;
          applyTheme(next);
          setTheme(next);
        }}
      >
        <option value="auto">Automatico</option>
        <option value="light">Chiaro</option>
        <option value="dark">Scuro</option>
      </select>
    </label>
  );
}
