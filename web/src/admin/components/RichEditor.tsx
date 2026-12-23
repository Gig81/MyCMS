import { TableKit } from '@tiptap/extension-table';
import { EditorContent, useEditor, useEditorState, type Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { useEffect, useState, type ReactNode } from 'react';
import { cx } from '../../shared/cx';
import styles from '../admin.module.css';
import { Select, TextInput } from '../fields';
import { Button, Modal } from '../ui';
import { ALIGNMENTS, Embed, FigureImage, MediaFile, ReadMore, embedUrl } from './editorNodes';
import { MediaPicker } from './MediaLibrary';

interface Props {
  label: string;
  value: string;
  onChange: (html: string) => void;
  /** Mostra il pulsante del separatore "Leggi tutto" (solo per gli articoli). */
  readMore?: boolean;
  /** Host ammessi negli iframe, per avvisare subito (il server li verifica comunque). */
  iframeHosts?: string[];
}

type Mode = 'visuale' | 'sorgente' | 'anteprima';

function countImagesWithoutAlt(html: string): number {
  if (!html.includes('<img')) return 0;
  const images = new DOMParser().parseFromString(html, 'text/html').querySelectorAll('img');
  return Array.from(images).filter((img) => (img.getAttribute('alt') ?? '').trim() === '').length;
}

function ToolButton({
  label,
  active = false,
  disabled = false,
  onClick,
  children,
}: {
  label: string;
  active?: boolean;
  disabled?: boolean;
  onClick: () => void;
  children: ReactNode;
}) {
  return (
    <button
      type="button"
      className={styles.iconButton}
      aria-label={label}
      title={label}
      aria-pressed={active}
      disabled={disabled}
      onClick={onClick}
    >
      {children}
    </button>
  );
}

interface FigureAttrs {
  src: string;
  alt: string;
  caption: string;
  align: string;
}

/** Proprietà dell'immagine selezionata: testo alternativo, didascalia, allineamento. */
function FigureDialog({
  initial,
  onSave,
  onClose,
}: {
  initial: FigureAttrs;
  onSave: (attrs: FigureAttrs) => void;
  onClose: () => void;
}) {
  const [attrs, setAttrs] = useState(initial);
  return (
    <Modal title="Immagine" onClose={onClose}>
      <div className={styles.form}>
        <TextInput
          label="Testo alternativo"
          value={attrs.alt}
          onChange={(alt) => {
            setAttrs({ ...attrs, alt });
          }}
          hint={
            attrs.alt === '' ? "Consigliato: descrive l'immagine a chi non la vede." : undefined
          }
        />
        <TextInput
          label="Didascalia"
          value={attrs.caption}
          onChange={(caption) => {
            setAttrs({ ...attrs, caption });
          }}
        />
        <Select
          label="Allineamento"
          value={attrs.align}
          onChange={(align) => {
            setAttrs({ ...attrs, align });
          }}
          options={ALIGNMENTS.map((a) => ({ value: a.value, label: a.label }))}
        />
        <Button
          variant="primary"
          onClick={() => {
            onSave(attrs);
          }}
        >
          Applica
        </Button>
      </div>
    </Modal>
  );
}

type MediaFileKind = 'audio' | 'video';

/**
 * Inserimento di un audio o di un video (P19): dalla media library oppure da un indirizzo https esterno
 * (l'host deve essere in Impostazioni → Contenuti; il server lo verifica e spiega l'errore).
 */
function MediaFileDialog({
  kind,
  onClose,
  onInsert,
}: {
  kind: MediaFileKind;
  onClose: () => void;
  onInsert: (src: string) => void;
}) {
  const [url, setUrl] = useState('');
  const [picking, setPicking] = useState(false);
  const [error, setError] = useState<string | undefined>(undefined);
  const noun = kind === 'audio' ? 'audio' : 'video';
  return (
    <Modal title={kind === 'audio' ? 'Inserisci un audio' : 'Inserisci un video'} onClose={onClose}>
      <div className={styles.form}>
        <Button
          variant="primary"
          onClick={() => {
            setPicking(true);
          }}
        >
          Scegli dalla media library
        </Button>
        <TextInput
          label={`Oppure indirizzo esterno del file ${noun}`}
          type="url"
          placeholder="https://"
          value={url}
          onChange={setUrl}
          error={error}
          hint="Solo https, da un host in Impostazioni → Contenuti → «Host ammessi per audio e video». Per YouTube o Vimeo usa il pulsante iframe."
        />
        <Button
          onClick={() => {
            if (!/^https:\/\/[^/\s]+/i.test(url.trim())) {
              setError("L'indirizzo deve iniziare con https://");
              return;
            }
            onInsert(url.trim());
          }}
        >
          Inserisci l'indirizzo
        </Button>
      </div>
      {picking && (
        <MediaPicker
          kind={kind}
          onClose={() => {
            setPicking(false);
          }}
          onPick={(media) => {
            setPicking(false);
            onInsert(media.html_src);
          }}
        />
      )}
    </Modal>
  );
}

function Toolbar({
  editor,
  readMore,
  iframeHosts,
  onPickImage,
  onEditImage,
  onPickMedia,
}: {
  editor: Editor;
  readMore: boolean;
  iframeHosts: string[];
  onPickImage: () => void;
  onEditImage: () => void;
  onPickMedia: (kind: MediaFileKind) => void;
}) {
  const state = useEditorState({
    editor,
    selector: ({ editor: e }) => ({
      bold: e.isActive('bold'),
      italic: e.isActive('italic'),
      h2: e.isActive('heading', { level: 2 }),
      h3: e.isActive('heading', { level: 3 }),
      h4: e.isActive('heading', { level: 4 }),
      bullet: e.isActive('bulletList'),
      ordered: e.isActive('orderedList'),
      quote: e.isActive('blockquote'),
      link: e.isActive('link'),
      table: e.isActive('table'),
      figure: e.isActive('figureImage'),
    }),
  });
  const chain = () => editor.chain().focus();
  const setLink = () => {
    const previous = (editor.getAttributes('link') as { href?: string }).href ?? '';
    const url = window.prompt(
      'Indirizzo del link (https://..., /percorso interno o vuoto per toglierlo)',
      previous,
    );
    if (url === null) return;
    if (url.trim() === '') {
      chain().unsetLink().run();
      return;
    }
    const internal = url.startsWith('/');
    // I link interni si salvano relativi alla cartella di installazione (vedi <base href> nella shell).
    chain()
      .extendMarkRange('link')
      .setLink({ href: internal ? url.slice(1) : url.trim(), target: internal ? null : '_blank' })
      .run();
  };
  const addEmbed = () => {
    const url = window.prompt(
      'Indirizzo del video o della mappa (YouTube, Vimeo o URL di incorporamento https)',
    );
    if (url === null || url.trim() === '') return;
    const src = embedUrl(url);
    const host = /^https:\/\/([^/]+)/i.exec(src)?.[1]?.toLowerCase();
    if (host === undefined || (iframeHosts.length > 0 && !iframeHosts.includes(host))) {
      window.alert(
        `Host non ammesso: ${host ?? src}. Gli host consentiti si impostano in Impostazioni (iframe).`,
      );
      return;
    }
    chain()
      .insertContent({ type: 'embed', attrs: { src, title: 'Contenuto incorporato' } })
      .run();
  };
  return (
    <div className={styles.editorToolbar} role="toolbar" aria-label="Formattazione">
      <ToolButton
        label="Paragrafo"
        onClick={() => {
          chain().setParagraph().run();
        }}
      >
        ¶
      </ToolButton>
      <ToolButton
        label="Titolo H2"
        active={state.h2}
        onClick={() => {
          chain().toggleHeading({ level: 2 }).run();
        }}
      >
        H2
      </ToolButton>
      <ToolButton
        label="Titolo H3"
        active={state.h3}
        onClick={() => {
          chain().toggleHeading({ level: 3 }).run();
        }}
      >
        H3
      </ToolButton>
      <ToolButton
        label="Titolo H4"
        active={state.h4}
        onClick={() => {
          chain().toggleHeading({ level: 4 }).run();
        }}
      >
        H4
      </ToolButton>
      <ToolButton
        label="Grassetto"
        active={state.bold}
        onClick={() => {
          chain().toggleBold().run();
        }}
      >
        <strong>G</strong>
      </ToolButton>
      <ToolButton
        label="Corsivo"
        active={state.italic}
        onClick={() => {
          chain().toggleItalic().run();
        }}
      >
        <em>C</em>
      </ToolButton>
      <ToolButton
        label="Elenco puntato"
        active={state.bullet}
        onClick={() => {
          chain().toggleBulletList().run();
        }}
      >
        •
      </ToolButton>
      <ToolButton
        label="Elenco numerato"
        active={state.ordered}
        onClick={() => {
          chain().toggleOrderedList().run();
        }}
      >
        1.
      </ToolButton>
      <ToolButton
        label="Citazione"
        active={state.quote}
        onClick={() => {
          chain().toggleBlockquote().run();
        }}
      >
        “”
      </ToolButton>
      <ToolButton label="Link" active={state.link} onClick={setLink}>
        🔗
      </ToolButton>
      <ToolButton label="Immagine dalla media library" onClick={onPickImage}>
        🖼
      </ToolButton>
      <ToolButton
        label="Modifica l'immagine selezionata"
        disabled={!state.figure}
        onClick={onEditImage}
      >
        ✎
      </ToolButton>
      <ToolButton label="Video o mappa (iframe)" onClick={addEmbed}>
        ▶
      </ToolButton>
      <ToolButton
        label="Audio (player)"
        onClick={() => {
          onPickMedia('audio');
        }}
      >
        ♪
      </ToolButton>
      <ToolButton
        label="Video da file (player)"
        onClick={() => {
          onPickMedia('video');
        }}
      >
        🎞
      </ToolButton>
      <ToolButton
        label="Inserisci tabella"
        onClick={() => {
          chain().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run();
        }}
      >
        ▦
      </ToolButton>
      <ToolButton
        label="Aggiungi riga"
        disabled={!state.table}
        onClick={() => {
          chain().addRowAfter().run();
        }}
      >
        +R
      </ToolButton>
      <ToolButton
        label="Aggiungi colonna"
        disabled={!state.table}
        onClick={() => {
          chain().addColumnAfter().run();
        }}
      >
        +C
      </ToolButton>
      <ToolButton
        label="Elimina riga"
        disabled={!state.table}
        onClick={() => {
          chain().deleteRow().run();
        }}
      >
        −R
      </ToolButton>
      <ToolButton
        label="Elimina colonna"
        disabled={!state.table}
        onClick={() => {
          chain().deleteColumn().run();
        }}
      >
        −C
      </ToolButton>
      <ToolButton
        label="Elimina tabella"
        disabled={!state.table}
        onClick={() => {
          chain().deleteTable().run();
        }}
      >
        ✕▦
      </ToolButton>
      <ToolButton
        label="Separatore"
        onClick={() => {
          chain().setHorizontalRule().run();
        }}
      >
        ―
      </ToolButton>
      {readMore && (
        <ToolButton
          label="Separatore Leggi tutto"
          onClick={() => {
            chain().insertContent({ type: 'readMore' }).run();
          }}
        >
          Leggi tutto
        </ToolButton>
      )}
    </div>
  );
}

/**
 * Editor dei campi HTML (A4): TipTap con paragrafi, H2–H4, enfasi, liste, citazioni, tabelle, link,
 * immagini dalla media library con didascalia e allineamento, iframe, audio e video (P19) e
 * separatore "Leggi tutto",
 * più modalità sorgente HTML e anteprima. Il server sanitizza comunque al salvataggio (§9.1).
 */
export function RichEditor({ label, value, onChange, readMore = false, iframeHosts = [] }: Props) {
  const [mode, setMode] = useState<Mode>('visuale');
  const [source, setSource] = useState(value);
  const [picking, setPicking] = useState(false);
  const [figure, setFigure] = useState<FigureAttrs | null>(null);
  const [mediaKind, setMediaKind] = useState<MediaFileKind | null>(null);

  const editor = useEditor({
    // Niente <style> iniettato: la CSP lo bloccherebbe (§9.1). Le regole di base sono in admin.module.css.
    injectCSS: false,
    extensions: [
      StarterKit.configure({
        heading: { levels: [2, 3, 4] },
        code: false,
        codeBlock: false,
        link: { openOnClick: false, autolink: true },
      }),
      TableKit.configure({ table: { resizable: false } }),
      FigureImage,
      Embed,
      MediaFile,
      ReadMore,
    ],
    content: value,
    editorProps: { attributes: { 'aria-label': label, role: 'textbox', 'aria-multiline': 'true' } },
    onUpdate: ({ editor: e }) => {
      onChange(e.getHTML());
    },
  });

  const missingAlt = countImagesWithoutAlt(value);
  /** Seleziona la prima immagine senza testo alternativo e ne apre le proprietà. */
  const fixAlt = () => {
    let position = -1;
    editor.state.doc.descendants((node, pos) => {
      if (position < 0 && node.type.name === 'figureImage' && !node.attrs.alt) {
        position = pos;
      }
      return position < 0;
    });
    if (position < 0) return;
    editor.commands.setNodeSelection(position);
    setFigure(editor.getAttributes('figureImage') as FigureAttrs);
  };

  // Contenuto sostituito dall'esterno (es. caricamento dell'articolo): si riallinea l'editor.
  useEffect(() => {
    if (!editor.isFocused && editor.getHTML() !== value) {
      editor.commands.setContent(value, { emitUpdate: false });
    }
  }, [editor, value]);

  const switchMode = (next: Mode) => {
    if (mode === 'sorgente') {
      editor.commands.setContent(source, { emitUpdate: false });
      onChange(editor.getHTML());
    }
    if (next === 'sorgente') {
      setSource(editor.getHTML());
    }
    setMode(next);
  };

  return (
    <div className={styles.field}>
      <span>{label}</span>
      <div className={styles.tabs} role="tablist" aria-label={`Modalità di ${label}`}>
        {(['visuale', 'sorgente', 'anteprima'] as const).map((m) => (
          <button
            key={m}
            type="button"
            role="tab"
            aria-selected={mode === m}
            className={cx(styles.tab, mode === m && styles.tabActive)}
            onClick={() => {
              switchMode(m);
            }}
          >
            {m === 'visuale' ? 'Editor' : m === 'sorgente' ? 'Sorgente HTML' : 'Anteprima'}
          </button>
        ))}
      </div>
      {missingAlt > 0 && (
        <div className={styles.altWarning} role="status">
          <span>
            {missingAlt === 1
              ? '1 immagine è senza testo alternativo.'
              : `${String(missingAlt)} immagini sono senza testo alternativo.`}{' '}
            Descrivilo per chi non vede le immagini (puoi salvare comunque).
          </span>
          {mode === 'visuale' && <Button onClick={fixAlt}>Aggiungi il testo alternativo</Button>}
        </div>
      )}
      <div className={styles.editor}>
        {mode === 'visuale' && (
          <>
            <Toolbar
              editor={editor}
              readMore={readMore}
              iframeHosts={iframeHosts}
              onPickImage={() => {
                setPicking(true);
              }}
              onEditImage={() => {
                setFigure(editor.getAttributes('figureImage') as FigureAttrs);
              }}
              onPickMedia={setMediaKind}
            />
            <div className={styles.editorContent}>
              <EditorContent editor={editor} />
            </div>
          </>
        )}
        {mode === 'sorgente' && (
          <textarea
            className={styles.textarea}
            aria-label={`${label}: sorgente HTML`}
            rows={18}
            value={source}
            onChange={(e) => {
              setSource(e.target.value);
              onChange(e.target.value);
            }}
          />
        )}
        {mode === 'anteprima' && (
          <div
            className={cx(styles.editorContent, 'prose')}
            dangerouslySetInnerHTML={{ __html: editor.getHTML() }}
          />
        )}
      </div>
      {picking && (
        <MediaPicker
          onClose={() => {
            setPicking(false);
          }}
          onPick={(media) => {
            setPicking(false);
            editor
              .chain()
              .focus()
              .insertContent({
                type: 'figureImage',
                attrs: { src: media.html_src, alt: media.alt, caption: '', align: '' },
              })
              .run();
          }}
        />
      )}
      {mediaKind !== null && (
        <MediaFileDialog
          kind={mediaKind}
          onClose={() => {
            setMediaKind(null);
          }}
          onInsert={(src) => {
            setMediaKind(null);
            editor
              .chain()
              .focus()
              .insertContent({ type: 'mediaFile', attrs: { kind: mediaKind, src } })
              .run();
          }}
        />
      )}
      {figure !== null && (
        <FigureDialog
          initial={figure}
          onClose={() => {
            setFigure(null);
          }}
          onSave={(attrs) => {
            setFigure(null);
            editor.chain().focus().updateAttributes('figureImage', attrs).run();
          }}
        />
      )}
    </div>
  );
}
