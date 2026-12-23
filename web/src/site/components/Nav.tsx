import {
  useCallback,
  useEffect,
  useId,
  useRef,
  useState,
  type FocusEvent,
  type KeyboardEvent,
  type RefObject,
} from 'react';
import { cx } from '../../shared/cx';
import { useLocation } from 'react-router';
import type { Schemas } from '../../shared/api';
import { AppLink } from './AppLink';
import styles from './Nav.module.css';

type NavItem = Schemas['NavItem'];

interface Props {
  items: NavItem[];
}

/** Larghezza da cui il menu è a tendine e non a drawer (la stessa di Nav.module.css). */
const DROPDOWN_MEDIA = '(min-width: 56rem)';

/** Chiude un menu aperto con un clic o un tocco fuori, o passando col mouse su un'altra voce. */
function useCloseOutside(
  ref: RefObject<HTMLElement | null>,
  open: boolean,
  close: () => void,
): void {
  useEffect(() => {
    if (!open) return;
    const outside = (target: EventTarget | null) =>
      target instanceof Node && ref.current !== null && !ref.current.contains(target);
    // Sul clic e non sulla pressione: nel drawer, chiudere un sottomenu alla pressione accorcia la
    // lista prima che il tocco finisca, e il clic cadrebbe sulla voce sbagliata.
    const onClick = (event: MouseEvent) => {
      if (outside(event.target)) close();
    };
    const onPointerOver = (event: PointerEvent) => {
      if (
        event.pointerType === 'mouse' &&
        // Solo per le tendine: nel drawer (stesso breakpoint di Nav.module.css) la lista si accorcerebbe
        // mentre il mouse va verso un'altra voce.
        window.matchMedia(DROPDOWN_MEDIA).matches &&
        outside(event.target) &&
        (event.target as Element).closest('[data-menu-item]') !== null
      ) {
        close();
      }
    };
    document.addEventListener('click', onClick);
    document.addEventListener('pointerover', onPointerOver);
    return () => {
      document.removeEventListener('click', onClick);
      document.removeEventListener('pointerover', onPointerOver);
    };
  }, [ref, open, close]);
}

/** Il focus è passato a un elemento fuori dal contenitore. */
function focusLeft(event: FocusEvent<HTMLElement>): boolean {
  return event.relatedTarget !== null && !event.currentTarget.contains(event.relatedTarget);
}

/**
 * Menu principale fino a 3 livelli (P2): a tendina su desktop, drawer su mobile. Le sottovoci si
 * aprono con il pulsante accanto alla voce (aria-expanded), ESC chiude e riporta il focus.
 */
export function Nav({ items }: Props) {
  const [drawerOpen, setDrawerOpen] = useState(false);
  const location = useLocation();
  const toggleRef = useRef<HTMLButtonElement>(null);
  const navRef = useRef<HTMLElement>(null);
  const menuId = useId();
  const closeDrawer = useCallback(() => {
    setDrawerOpen(false);
  }, []);
  useCloseOutside(navRef, drawerOpen, closeDrawer);

  // Cambio di pagina: si chiude il drawer (aggiornamento durante il rendering, senza effetto).
  const [lastPath, setLastPath] = useState(location.pathname);
  if (lastPath !== location.pathname) {
    setLastPath(location.pathname);
    setDrawerOpen(false);
  }

  const onKeyDown = (event: KeyboardEvent<HTMLElement>) => {
    if (event.key === 'Escape' && drawerOpen) {
      setDrawerOpen(false);
      toggleRef.current?.focus();
    }
  };

  if (items.length === 0) {
    return null;
  }

  return (
    <nav
      ref={navRef}
      className={styles.nav}
      aria-label="Menu principale"
      onKeyDown={onKeyDown}
      onBlur={(event) => {
        if (focusLeft(event)) setDrawerOpen(false);
      }}
    >
      <button
        ref={toggleRef}
        type="button"
        className={styles.drawerToggle}
        aria-expanded={drawerOpen}
        aria-controls={menuId}
        onClick={() => {
          setDrawerOpen((open) => !open);
        }}
      >
        <span aria-hidden="true" className={styles.burger} />
        Menu
      </button>
      <ul id={menuId} className={cx(styles.level1, drawerOpen ? styles.open : '')}>
        {items.map((item) => (
          <MenuEntry key={item.id} item={item} depth={1} />
        ))}
      </ul>
    </nav>
  );
}

function MenuEntry({ item, depth }: { item: NavItem; depth: number }) {
  const [open, setOpen] = useState(false);
  const itemRef = useRef<HTMLLIElement>(null);
  const close = useCallback(() => {
    setOpen(false);
  }, []);
  useCloseOutside(itemRef, open, close);
  const submenuId = useId();
  const location = useLocation();
  const hasChildren = item.children.length > 0;
  const current =
    !item.external &&
    (location.pathname === item.url ||
      (item.url !== '/' && location.pathname.startsWith(`${item.url}/`)));

  const [lastPath, setLastPath] = useState(location.pathname);
  if (lastPath !== location.pathname) {
    setLastPath(location.pathname);
    setOpen(false);
  }

  return (
    <li
      ref={itemRef}
      data-menu-item=""
      className={cx(styles.item, open ? styles.expanded : '')}
      onBlur={(event) => {
        // Nel drawer un sottomenu resta aperto finché il focus è nel menu: chiuderlo quando una
        // pressione sposta il focus su un'altra voce accorcerebbe la lista prima del clic, che
        // cadrebbe sulla voce sbagliata. Lo chiude il clic fuori (useCloseOutside) o l'uscita dal menu.
        if (!focusLeft(event)) return;
        const inNav = event.relatedTarget?.closest('nav') === event.currentTarget.closest('nav');
        if (!inNav || window.matchMedia(DROPDOWN_MEDIA).matches) setOpen(false);
      }}
      onKeyDown={(event) => {
        if (event.key === 'Escape' && open) {
          event.stopPropagation();
          setOpen(false);
          event.currentTarget.querySelector('button')?.focus();
        }
      }}
    >
      <span className={styles.row}>
        <AppLink url={item.url} className={cx(styles.link, current ? styles.current : '')}>
          {item.title}
        </AppLink>
        {hasChildren && (
          <button
            type="button"
            className={styles.subToggle}
            aria-expanded={open}
            aria-controls={submenuId}
            onClick={() => {
              setOpen((value) => !value);
            }}
          >
            <span className="visually-hidden">Sottomenu di {item.title}</span>
            <span aria-hidden="true" className={styles.chevron} />
          </button>
        )}
      </span>
      {hasChildren && (
        <ul id={submenuId} className={cx(styles.submenu, depth > 1 ? styles.nested : '')}>
          {item.children.map((child) => (
            <MenuEntry key={child.id} item={child} depth={depth + 1} />
          ))}
        </ul>
      )}
    </li>
  );
}
