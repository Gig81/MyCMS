import { useEffect, useState } from 'react';
import { getHealth } from '../shared/api';
import styles from './App.module.css';

type ApiState = 'loading' | 'ok' | 'error';

const labels: Record<ApiState, string> = {
  loading: 'verifica in corso…',
  ok: 'raggiungibile',
  error: 'non raggiungibile',
};

/** Pagina provvisoria di F0: verifica che SPA e API comunichino. Il sito vero arriva in F4. */
export function App() {
  const [api, setApi] = useState<ApiState>('loading');

  useEffect(() => {
    let active = true;
    getHealth()
      .then((health) => {
        if (active) setApi(health.status === 'ok' ? 'ok' : 'error');
      })
      .catch(() => {
        if (active) setApi('error');
      });
    return () => {
      active = false;
    };
  }, []);

  return (
    <main className={styles.main}>
      <h1>MyCms</h1>
      <p className={styles.status} role="status">
        API: <span className={styles[api]}>{labels[api]}</span>
      </p>
    </main>
  );
}
