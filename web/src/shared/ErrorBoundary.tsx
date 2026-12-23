import { Component, type ReactNode } from 'react';
import styles from './ErrorBoundary.module.css';

/** Errore imprevisto (o chunk non scaricabile): messaggio accessibile e ricarica, mai pagina bianca. */
export class ErrorBoundary extends Component<{ children: ReactNode }, { failed: boolean }> {
  override state = { failed: false };

  static getDerivedStateFromError(): { failed: boolean } {
    return { failed: true };
  }

  override render() {
    if (!this.state.failed) {
      return this.props.children;
    }
    return (
      <main className={styles.box}>
        <div role="alert">
          <h1>Qualcosa è andato storto</h1>
          <p>Non è stato possibile mostrare la pagina. Ricaricandola di solito si risolve.</p>
        </div>
        <button
          type="button"
          className={styles.button}
          onClick={() => {
            window.location.reload();
          }}
        >
          Ricarica
        </button>
      </main>
    );
  }
}
