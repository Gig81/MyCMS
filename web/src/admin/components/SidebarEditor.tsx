import { useRef, useState } from 'react';
import { sendJson, type Schemas } from '../../shared/api';
import styles from '../admin.module.css';
import { Checkbox, Select, TextInput } from '../fields';
import { Button, ConfirmButton, Notice, errorMessage, useAction, useApi } from '../ui';
import {
  BLOCK_TYPE_LABELS,
  BlockContentFields,
  defaultConfig,
  type BlockType,
} from './BlockFields';

export type SidebarValue = Schemas['ContentSidebar'];
type SidebarBlock = Schemas['SidebarBlock'];

export const MAX_WIDGETS = 10;
export const DEFAULT_SIDEBAR: SidebarValue = { mode: 'append', show_visits: true, blocks: [] };

/** Tipi offerti per i widget di un contenuto (login e profili restano blocchi globali). */
const WIDGET_TYPES: BlockType[] = [
  'html',
  'image',
  'gallery',
  'audio',
  'video',
  'iframe',
  'visit_counter',
  'latest_articles',
];

/** Visite della pagina con il pulsante per azzerarle (A20). */
function VisitsLine({ subject, fallback }: { subject: string; fallback?: number }) {
  const visits = useApi<Schemas['AdminVisits']>(['visits'], '/api/admin/visits');
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const reset = useAction(
    () => sendJson('POST', '/api/admin/visits/reset', { subjects: [subject] }),
    ['visits', 'articles'],
  );
  const hits =
    visits.data === undefined
      ? fallback
      : (visits.data.data.find((row) => row.subject === subject)?.hits ?? 0);
  return (
    <div className={styles.row}>
      <span>
        Visite di questa pagina: <strong>{hits ?? '…'}</strong>
      </span>
      <ConfirmButton
        label="Azzera le visite"
        question="Azzerare il contatore delle visite di questa pagina?"
        onConfirm={() => {
          reset.mutate(undefined, {
            onSuccess: () => {
              setNotice({ kind: 'ok', text: 'Contatore azzerato.' });
            },
            onError: (e) => {
              setNotice({ kind: 'error', text: errorMessage(e) });
            },
          });
        }}
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
    </div>
  );
}

/**
 * Colonna destra personalizzata di un articolo o di una pagina (P21, A19): modalità, contatore visite
 * e fino a 10 widget con gli stessi tipi dei blocchi.
 */
export function SidebarEditor({
  value,
  onChange,
  errors,
  visitSubject,
  visitHits,
}: {
  value: SidebarValue;
  onChange: (value: SidebarValue) => void;
  errors: Record<string, string>;
  /** Soggetto del contatore della pagina (null se la pagina non si conta o non è ancora salvata). */
  visitSubject: string | null;
  visitHits?: number;
}) {
  const [newType, setNewType] = useState<BlockType>('html');
  // Chiavi stabili dei widget, così gli editor non si scambiano lo stato quando si riordina.
  const nextKey = useRef(value.blocks.length);
  const [keys, setKeys] = useState(() => value.blocks.map((_, i) => i));

  const setBlocks = (blocks: SidebarBlock[], nextKeys: number[]) => {
    setKeys(nextKeys);
    onChange({ ...value, blocks });
  };
  const update = (index: number, block: SidebarBlock) => {
    setBlocks(
      value.blocks.map((b, i) => (i === index ? block : b)),
      keys,
    );
  };
  const move = (index: number, delta: number) => {
    const blocks = [...value.blocks];
    const k = [...keys];
    const [block] = blocks.splice(index, 1);
    const [key] = k.splice(index, 1);
    if (block === undefined || key === undefined) return;
    blocks.splice(index + delta, 0, block);
    k.splice(index + delta, 0, key);
    setBlocks(blocks, k);
  };

  return (
    <fieldset className={styles.card}>
      <legend>Colonna destra</legend>
      {errors.sidebar !== undefined && <p className={styles.warning}>{errors.sidebar}</p>}
      <div className={styles.grid2}>
        <Select
          label="Widget di questa pagina"
          value={value.mode}
          onChange={(mode) => {
            onChange({ ...value, mode });
          }}
          options={[
            { value: 'append', label: 'Sopra i blocchi del sito' },
            { value: 'replace', label: 'Al posto dei blocchi del sito' },
          ]}
        />
        <div>
          <Checkbox
            label="Mostra il contatore visite del sito"
            checked={value.show_visits}
            onChange={(show_visits) => {
              onChange({ ...value, show_visits });
            }}
          />
          <p className={styles.hint}>Vale per il blocco «Contatore visite» globale.</p>
        </div>
      </div>
      {visitSubject !== null && <VisitsLine subject={visitSubject} fallback={visitHits} />}

      <ol className={styles.widgetList}>
        {value.blocks.map((block, i) => {
          const prefix = `sidebar.blocks.${String(i)}.`;
          return (
            <li key={keys[i] ?? i} className={styles.card}>
              <div className={styles.row}>
                <strong>
                  {i + 1}. {BLOCK_TYPE_LABELS[block.type]}
                </strong>
                <Button
                  disabled={i === 0}
                  aria-label="Sposta su"
                  onClick={() => {
                    move(i, -1);
                  }}
                >
                  ↑
                </Button>
                <Button
                  disabled={i === value.blocks.length - 1}
                  aria-label="Sposta giù"
                  onClick={() => {
                    move(i, 1);
                  }}
                >
                  ↓
                </Button>
                <Button
                  onClick={() => {
                    setBlocks(
                      value.blocks.filter((_, j) => j !== i),
                      keys.filter((_, j) => j !== i),
                    );
                  }}
                >
                  Rimuovi
                </Button>
              </div>
              <div className={styles.grid2}>
                <TextInput
                  label="Titolo"
                  value={block.title}
                  maxLength={200}
                  onChange={(title) => {
                    update(i, { ...block, title });
                  }}
                  error={errors[`${prefix}title`]}
                />
                <Checkbox
                  label="Mostra il titolo"
                  checked={block.show_title}
                  onChange={(show_title) => {
                    update(i, { ...block, show_title });
                  }}
                />
              </div>
              <BlockContentFields
                value={{ type: block.type, config: block.config, content_html: block.content_html }}
                onChange={(content) => {
                  update(i, { ...block, ...content });
                }}
                errors={errors}
                errorPrefix={prefix}
              />
            </li>
          );
        })}
      </ol>

      {value.blocks.length < MAX_WIDGETS ? (
        <div className={styles.row}>
          <Select
            label="Nuovo widget"
            value={newType}
            onChange={setNewType}
            options={WIDGET_TYPES.map((type) => ({ value: type, label: BLOCK_TYPE_LABELS[type] }))}
          />
          <Button
            onClick={() => {
              const key = nextKey.current++;
              setBlocks(
                [
                  ...value.blocks,
                  {
                    type: newType,
                    title: '',
                    show_title: true,
                    config: defaultConfig(newType),
                    content_html: '',
                  },
                ],
                [...keys, key],
              );
            }}
          >
            Aggiungi widget
          </Button>
        </div>
      ) : (
        <p className={styles.hint}>Al massimo {MAX_WIDGETS} widget.</p>
      )}
    </fieldset>
  );
}
