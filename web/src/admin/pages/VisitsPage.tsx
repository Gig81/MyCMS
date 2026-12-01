import { useState } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';
import styles from '../admin.module.css';
import {
  ConfirmButton,
  Notice,
  PageHeader,
  errorMessage,
  formatDateTime,
  useAction,
  useApi,
} from '../ui';

type Visits = Schemas['AdminVisits'];

const TYPE_LABELS: Record<Visits['data'][number]['type'], string> = {
  article: 'Articolo',
  category: 'Categoria',
  album: 'Album',
  tag: 'Tag',
  home: 'Home',
  album_index: 'Indice album',
  contact: 'Contatti',
};

function countryName(code: string): string {
  try {
    return new Intl.DisplayNames(['it'], { type: 'region' }).of(code) ?? code;
  } catch {
    return code;
  }
}

/**
 * Contatore visite (A20): totale del sito, paesi, visite per pagina e articolo, azzeramento. Per
 * nascondere il contatore sul sito si spegne il blocco «Contatore visite» (Blocchi) o lo si nasconde
 * sulla singola pagina (colonna destra).
 */
export function VisitsPage() {
  const visits = useApi<Visits>(['visits'], '/api/admin/visits');
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const reset = useAction(
    (body: { subjects?: string[]; all?: boolean }) =>
      sendJson('POST', '/api/admin/visits/reset', body),
    ['visits', 'articles'],
  );
  const run = (body: { subjects?: string[]; all?: boolean }, text: string) => {
    reset.mutate(body, {
      onSuccess: () => {
        setNotice({ kind: 'ok', text });
      },
      onError: (e) => {
        setNotice({ kind: 'error', text: errorMessage(e) });
      },
    });
  };
  const data = visits.data;
  return (
    <>
      <PageHeader
        title="Visite"
        actions={
          <ConfirmButton
            label="Azzera tutto"
            question="Azzerare tutti i contatori (pagine, articoli, totale del sito e paesi)?"
            onConfirm={() => {
              run({ all: true }, 'Tutti i contatori sono stati azzerati.');
            }}
          />
        }
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <p className={styles.hint}>
        Una visita conta una volta al giorno per visitatore e pagina; bot, anteprime dei link e
        amministratori non contano. Gli indirizzi IP non vengono salvati.
      </p>
      {data !== undefined && (
        <>
          <section className={styles.card} aria-label="Totale del sito">
            <h2>Visitatori del sito: {data.site.hits}</h2>
            <p className={styles.muted}>
              {data.site.reset_at === null
                ? 'Mai azzerato.'
                : `Azzerato il ${formatDateTime(data.site.reset_at)}.`}
            </p>
            <ConfirmButton
              label="Azzera il totale"
              question="Azzerare il totale dei visitatori del sito?"
              onConfirm={() => {
                run({ subjects: ['site'] }, 'Totale del sito azzerato.');
              }}
            />
          </section>

          <h2>Paesi</h2>
          {!data.geoip_available && (
            <Notice kind="error">
              Il database dei paesi (DB-IP Lite) non è installato: i paesi non vengono registrati. È
              incluso nel pacchetto di rilascio (vedi docs/04-operativita.md).
            </Notice>
          )}
          {data.countries.length === 0 ? (
            <p className={styles.muted}>Nessun dato.</p>
          ) : (
            <>
              <table className={styles.table}>
                <thead>
                  <tr>
                    <th scope="col">Paese</th>
                    <th scope="col">Visitatori</th>
                  </tr>
                </thead>
                <tbody>
                  {data.countries.map((c) => (
                    <tr key={c.country}>
                      <td>
                        {countryName(c.country)} ({c.country})
                      </td>
                      <td>{c.hits}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
              <ConfirmButton
                label="Azzera i paesi"
                question="Azzerare le statistiche dei paesi?"
                onConfirm={() => {
                  run({ subjects: ['countries'] }, 'Statistiche dei paesi azzerate.');
                }}
              />
            </>
          )}

          <h2>Pagine e articoli</h2>
          {data.data.length === 0 ? (
            <p className={styles.muted}>Nessuna visita registrata.</p>
          ) : (
            <table className={styles.table}>
              <thead>
                <tr>
                  <th scope="col">Pagina</th>
                  <th scope="col">Tipo</th>
                  <th scope="col">Visite</th>
                  <th scope="col">Azioni</th>
                </tr>
              </thead>
              <tbody>
                {data.data.map((row) => (
                  <tr key={row.subject}>
                    <td>
                      {row.url === null ? (
                        row.title
                      ) : (
                        <a href={withBase(row.url)} target="_blank" rel="noopener">
                          {row.title}
                        </a>
                      )}
                    </td>
                    <td>{TYPE_LABELS[row.type]}</td>
                    <td>{row.hits}</td>
                    <td>
                      <ConfirmButton
                        label="Azzera"
                        question={`Azzerare le visite di «${row.title}»?`}
                        onConfirm={() => {
                          run({ subjects: [row.subject] }, `Visite di «${row.title}» azzerate.`);
                        }}
                      />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </>
      )}
    </>
  );
}
