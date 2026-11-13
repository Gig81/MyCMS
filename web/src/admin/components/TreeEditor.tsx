import { useState, type ReactNode } from 'react';
import { cx } from '../../shared/cx';
import styles from '../admin.module.css';

export interface TreeNode {
  id: number;
  parent_id: number | null;
}

export interface TreeItem {
  id: number;
  parent_id: number | null;
  ordering: number;
}

/**
 * Operazioni pure sull'albero (testate a parte): restituiscono il nuovo elenco { id, parent_id, ordering }
 * per PUT .../tree, con l'ordine dei fratelli rinumerato da 0.
 */
export function flatten(nodes: TreeNode[]): TreeItem[] {
  const children = new Map<number | null, TreeNode[]>();
  for (const node of nodes) {
    const list = children.get(node.parent_id) ?? [];
    list.push(node);
    children.set(node.parent_id, list);
  }
  const result: TreeItem[] = [];
  const walk = (parent: number | null) => {
    (children.get(parent) ?? []).forEach((node, ordering) => {
      result.push({ id: node.id, parent_id: parent, ordering });
      walk(node.id);
    });
  };
  walk(null);
  return result;
}

function siblings(items: TreeItem[], parent: number | null): TreeItem[] {
  return items.filter((i) => i.parent_id === parent).sort((a, b) => a.ordering - b.ordering);
}

function renumber(items: TreeItem[], parent: number | null, ordered: TreeItem[]): TreeItem[] {
  const order = new Map(ordered.map((item, i) => [item.id, i]));
  return items.map((item) =>
    item.parent_id === parent && order.has(item.id)
      ? { ...item, ordering: order.get(item.id) ?? 0 }
      : item,
  );
}

export function isDescendant(items: TreeItem[], id: number, ancestor: number): boolean {
  let current = items.find((i) => i.id === id)?.parent_id ?? null;
  for (let guard = 0; current !== null && guard < items.length; guard++) {
    if (current === ancestor) return true;
    current = items.find((i) => i.id === current)?.parent_id ?? null;
  }
  return false;
}

/** Su o giù tra i fratelli. */
export function moveSibling(items: TreeItem[], id: number, delta: -1 | 1): TreeItem[] {
  const item = items.find((i) => i.id === id);
  if (item === undefined) return items;
  const list = siblings(items, item.parent_id);
  const index = list.findIndex((i) => i.id === id);
  const target = index + delta;
  if (target < 0 || target >= list.length) return items;
  const reordered = [...list];
  [reordered[index], reordered[target]] = [
    reordered[target] as TreeItem,
    reordered[index] as TreeItem,
  ];
  return renumber(items, item.parent_id, reordered);
}

/** Rientro: diventa l'ultimo figlio del fratello precedente. */
export function indent(items: TreeItem[], id: number): TreeItem[] {
  const item = items.find((i) => i.id === id);
  if (item === undefined) return items;
  const list = siblings(items, item.parent_id);
  const previous = list[list.findIndex((i) => i.id === id) - 1];
  return previous === undefined ? items : moveInto(items, id, previous.id);
}

/** Esce di un livello: subito dopo il genitore. */
export function outdent(items: TreeItem[], id: number): TreeItem[] {
  const item = items.find((i) => i.id === id);
  const parent = item?.parent_id == null ? undefined : items.find((i) => i.id === item.parent_id);
  if (item === undefined || parent === undefined) return items;
  const grand = parent.parent_id;
  const oldSiblings = siblings(items, item.parent_id).filter((i) => i.id !== id);
  const newSiblings = siblings(items, grand);
  newSiblings.splice(newSiblings.findIndex((i) => i.id === parent.id) + 1, 0, {
    ...item,
    parent_id: grand,
  });
  const moved = items.map((i) => (i.id === id ? { ...i, parent_id: grand } : i));
  return renumber(renumber(moved, item.parent_id, oldSiblings), grand, newSiblings);
}

/** Sposta `id` come ultimo figlio di `parent` (null = radice). Ignora i cicli. */
export function moveInto(items: TreeItem[], id: number, parent: number | null): TreeItem[] {
  if (parent === id || (parent !== null && isDescendant(items, parent, id))) return items;
  const item = items.find((i) => i.id === id);
  if (item === undefined) return items;
  const oldParent = item.parent_id;
  const last = siblings(items, parent).filter((i) => i.id !== id).length;
  const moved = items.map((i) => (i.id === id ? { ...i, parent_id: parent, ordering: last } : i));
  return renumber(moved, oldParent, siblings(moved, oldParent));
}

interface Props<T extends TreeNode> {
  nodes: T[];
  label: (node: T) => ReactNode;
  actions?: (node: T) => ReactNode;
  onSave: (items: TreeItem[]) => void;
  saving?: boolean;
  maxDepth?: number;
}

/**
 * Albero riordinabile (A6, A8): trascinamento (sulla riga = dentro come ultimo figlio) e pulsanti da
 * tastiera per su/giù, rientro ed uscita di livello. Le modifiche si salvano in blocco.
 */
export function TreeEditor<T extends TreeNode>({
  nodes,
  label,
  actions,
  onSave,
  saving = false,
  maxDepth,
}: Props<T>) {
  const [items, setItems] = useState<TreeItem[] | null>(null);
  const [dragged, setDragged] = useState<number | null>(null);
  const [over, setOver] = useState<number | 'root' | null>(null);
  const current = items ?? flatten(nodes);
  const byId = new Map(nodes.map((n) => [n.id, n]));
  const dirty = items !== null;

  const depth = (id: number): number => {
    let d = 1;
    let parent = current.find((i) => i.id === id)?.parent_id ?? null;
    while (parent !== null && d < 50) {
      d++;
      parent = current.find((i) => i.id === parent)?.parent_id ?? null;
    }
    return d;
  };

  const render = (parent: number | null): ReactNode => {
    const list = siblings(current, parent);
    if (list.length === 0) return null;
    return (
      <ul className={styles.tree}>
        {list.map((item, index) => {
          const node = byId.get(item.id);
          if (node === undefined) return null;
          const canIndent = index > 0 && (maxDepth === undefined || depth(item.id) < maxDepth);
          return (
            <li key={item.id}>
              <div
                className={cx(styles.treeRow, over === item.id && styles.dropTarget)}
                draggable
                onDragStart={(e) => {
                  setDragged(item.id);
                  e.dataTransfer.effectAllowed = 'move';
                }}
                onDragOver={(e) => {
                  if (dragged !== null && dragged !== item.id) {
                    e.preventDefault();
                    setOver(item.id);
                  }
                }}
                onDragLeave={() => {
                  setOver(null);
                }}
                onDrop={(e) => {
                  e.preventDefault();
                  if (dragged !== null) setItems(moveInto(current, dragged, item.id));
                  setDragged(null);
                  setOver(null);
                }}
              >
                <span className={styles.treeTitle}>{label(node)}</span>
                <button
                  type="button"
                  className={styles.iconButton}
                  disabled={index === 0}
                  onClick={() => {
                    setItems(moveSibling(current, item.id, -1));
                  }}
                  aria-label="Sposta su"
                >
                  ↑
                </button>
                <button
                  type="button"
                  className={styles.iconButton}
                  disabled={index === list.length - 1}
                  onClick={() => {
                    setItems(moveSibling(current, item.id, 1));
                  }}
                  aria-label="Sposta giù"
                >
                  ↓
                </button>
                <button
                  type="button"
                  className={styles.iconButton}
                  disabled={!canIndent}
                  onClick={() => {
                    setItems(indent(current, item.id));
                  }}
                  aria-label="Sposta dentro la voce precedente"
                >
                  →
                </button>
                <button
                  type="button"
                  className={styles.iconButton}
                  disabled={item.parent_id === null}
                  onClick={() => {
                    setItems(outdent(current, item.id));
                  }}
                  aria-label="Sposta al livello superiore"
                >
                  ←
                </button>
                {actions?.(node)}
              </div>
              {render(item.id)}
            </li>
          );
        })}
      </ul>
    );
  };

  return (
    <div>
      <div
        className={cx(styles.muted, over === 'root' && styles.dropTarget)}
        onDragOver={(e) => {
          if (dragged !== null) {
            e.preventDefault();
            setOver('root');
          }
        }}
        onDrop={(e) => {
          e.preventDefault();
          if (dragged !== null) setItems(moveInto(current, dragged, null));
          setDragged(null);
          setOver(null);
        }}
      >
        Trascina una voce su un'altra per spostarla dentro, o qui per portarla al primo livello. In
        alternativa usa i pulsanti.
      </div>
      {render(null)}
      {dirty && (
        <div className={styles.toolbar}>
          <button
            type="button"
            className={cx(styles.button, styles.primary)}
            disabled={saving}
            onClick={() => {
              onSave(current);
            }}
          >
            Salva l'ordine
          </button>
          <button
            type="button"
            className={styles.button}
            onClick={() => {
              setItems(null);
            }}
          >
            Annulla
          </button>
        </div>
      )}
    </div>
  );
}

/** Dopo il salvataggio si riparte dai dati del server. */
export function useTreeKey(): [number, () => void] {
  const [key, setKey] = useState(0);
  return [
    key,
    () => {
      setKey((k) => k + 1);
    },
  ];
}
