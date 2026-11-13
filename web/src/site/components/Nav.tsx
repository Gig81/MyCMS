import { useId, useRef, useState, type KeyboardEvent } from 'react';
import { cx } from '../../shared/cx';
import { useLocation } from 'react-router';
import type { Schemas } from '../../shared/api';
import { AppLink } from './AppLink';
import styles from './Nav.module.css';

type NavItem = Schemas['NavItem'];

interface Props {
  items: NavItem[];
}

/**
 * Menu principale fino a 3 livelli (P2): a tendina su desktop, drawer su mobile. Le sottovoci si
 * aprono con il pulsante accanto alla voce (aria-expanded), ESC chiude e riporta il focus.
 */
export function Nav({ items }: Props) {
  const [drawerOpen, setDrawerOpen] = useState(false);
  const location = useLocation();
  const toggleRef = useRef<HTMLButtonElement>(null);
  const menuId = useId();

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
    <nav className={styles.nav} aria-label="Menu principale" onKeyDown={onKeyDown}>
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
      className={cx(styles.item, open ? styles.expanded : '')}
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
