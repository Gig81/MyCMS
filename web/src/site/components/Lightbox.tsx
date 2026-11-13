import { useCallback, useEffect, useRef, type PointerEvent } from 'react';
import { cx } from '../../shared/cx';
import type { Schemas } from '../../shared/api';
import styles from './Lightbox.module.css';
import { Picture } from './Picture';

type Photo = Schemas['Photo'];

interface Props {
  photos: Photo[];
  index: number;
  onChange: (index: number) => void;
  onClose: () => void;
}

const SWIPE_THRESHOLD = 50;

/**
 * Lightbox degli album (P9, §9.4): frecce, tastiera (←, →, Esc), swipe, didascalia e contatore.
 * Il focus resta nel dialogo e torna all'elemento di partenza alla chiusura.
 */
export function Lightbox({ photos, index, onChange, onClose }: Props) {
  const dialogRef = useRef<HTMLDivElement>(null);
  const closeRef = useRef<HTMLButtonElement>(null);
  const swipeStart = useRef<number | null>(null);
  const count = photos.length;
  const photo = photos[index];

  const previous = useCallback(() => {
    onChange((index - 1 + count) % count);
  }, [index, count, onChange]);
  const next = useCallback(() => {
    onChange((index + 1) % count);
  }, [index, count, onChange]);

  useEffect(() => {
    const opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const overflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    closeRef.current?.focus();
    return () => {
      document.body.style.overflow = overflow;
      opener?.focus();
    };
  }, []);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        onClose();
      } else if (event.key === 'ArrowLeft') {
        previous();
      } else if (event.key === 'ArrowRight') {
        next();
      } else if (event.key === 'Tab') {
        // Trappola del focus: si resta tra i pulsanti del dialogo.
        const focusable = dialogRef.current?.querySelectorAll<HTMLElement>('button') ?? [];
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last?.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first?.focus();
        }
      }
    };
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
    };
  }, [onClose, previous, next]);

  if (photo === undefined) {
    return null;
  }
  const onPointerDown = (event: PointerEvent) => {
    swipeStart.current = event.clientX;
  };
  const onPointerUp = (event: PointerEvent) => {
    if (swipeStart.current === null) {
      return;
    }
    const delta = event.clientX - swipeStart.current;
    swipeStart.current = null;
    if (Math.abs(delta) > SWIPE_THRESHOLD) {
      if (delta > 0) previous();
      else next();
    }
  };
  const label = photo.caption !== '' ? photo.caption : photo.image.alt;

  return (
    <div
      className={styles.backdrop}
      ref={dialogRef}
      role="dialog"
      aria-modal="true"
      aria-label={`Foto ${String(index + 1)} di ${String(count)}`}
    >
      <button
        ref={closeRef}
        type="button"
        className={cx(styles.button, styles.close)}
        onClick={onClose}
      >
        <span aria-hidden="true">×</span>
        <span className="visually-hidden">Chiudi</span>
      </button>
      <figure className={styles.figure} onPointerDown={onPointerDown} onPointerUp={onPointerUp}>
        <Picture
          image={photo.image}
          sizes="100vw"
          fallback="large"
          eager
          className={styles.image}
        />
        <figcaption className={styles.caption}>
          <span className={styles.counter}>
            {index + 1} / {count}
          </span>
          {label !== '' && <span>{label}</span>}
        </figcaption>
      </figure>
      {count > 1 && (
        <>
          <button type="button" className={cx(styles.button, styles.previous)} onClick={previous}>
            <span aria-hidden="true">‹</span>
            <span className="visually-hidden">Foto precedente</span>
          </button>
          <button type="button" className={cx(styles.button, styles.next)} onClick={next}>
            <span aria-hidden="true">›</span>
            <span className="visually-hidden">Foto successiva</span>
          </button>
        </>
      )}
    </div>
  );
}
