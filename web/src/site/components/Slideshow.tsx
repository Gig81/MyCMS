import { useContext, useEffect, useState } from 'react';
import { cx } from '../../shared/cx';
import type { Schemas } from '../../shared/api';
import { SidebarContext } from '../layoutContext';
import { AppLink } from './AppLink';
import { Picture } from './Picture';
import styles from './Slideshow.module.css';

type Slide = Schemas['Site']['settings']['home_slides'][number];

export const SLIDE_INTERVAL = 6000;

// Larghezze reali della colonna del contenuto (Layout.module.css): pagina al massimo 74rem con
// 1.25rem per lato; da 62rem la sidebar toglie 19rem più 3rem di spazio.
const SIZES_WITH_SIDEBAR =
  '(min-width: 74rem) 49.5rem, (min-width: 62rem) calc(100vw - 24.5rem), calc(100vw - 2.5rem)';
const SIZES_FULL = '(min-width: 74rem) 71.5rem, calc(100vw - 2.5rem)';

function prefersReducedMotion(): boolean {
  return (
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches
  );
}

/**
 * Slideshow della home (P3, §9.4): avanzamento automatico disattivabile, mai automatico con
 * prefers-reduced-motion, in pausa al passaggio del mouse o con il focus; frecce e punti accessibili.
 */
export function Slideshow({ slides }: { slides: Slide[] }) {
  const [index, setIndex] = useState(0);
  const [playing, setPlaying] = useState(() => !prefersReducedMotion());
  const [hovered, setHovered] = useState(false);
  const count = slides.length;
  const sizes = useContext(SidebarContext) ? SIZES_WITH_SIDEBAR : SIZES_FULL;
  // La slide appena lasciata resta nel DOM (è già scaricata) per la dissolvenza.
  const [seen, setSeen] = useState({ current: 0, previous: 0 });
  if (seen.current !== index) {
    setSeen({ current: index, previous: seen.current });
  }

  useEffect(() => {
    if (!playing || hovered || count < 2) {
      return;
    }
    const timer = setInterval(() => {
      setIndex((i) => (i + 1) % count);
    }, SLIDE_INTERVAL);
    return () => {
      clearInterval(timer);
    };
  }, [playing, hovered, count]);

  // La prima slide dà il rapporto a tutte, così l'altezza non cambia scorrendo.
  const first = slides[0]?.image;
  if (first === undefined) {
    return null;
  }
  const go = (next: number) => {
    setIndex(((next % count) + count) % count);
  };

  return (
    <section
      className={styles.slideshow}
      aria-roledescription="carosello"
      aria-label="In evidenza"
      onMouseEnter={() => {
        setHovered(true);
      }}
      onMouseLeave={() => {
        setHovered(false);
      }}
      onFocus={() => {
        setHovered(true);
      }}
      onBlur={() => {
        setHovered(false);
      }}
    >
      <div className={styles.viewport} aria-live={playing ? 'off' : 'polite'}>
        {/* Segnaposto con il rapporto dell'immagine: viewBox non è uno stile inline (CSP). */}
        <svg
          className={styles.sizer}
          viewBox={`0 0 ${String(first.width)} ${String(first.height)}`}
          aria-hidden="true"
          focusable="false"
        />
        {slides.map((slide, i) => (
          <div
            key={slide.media_id}
            className={cx(styles.slide, i === index ? styles.active : '')}
            role="group"
            aria-roledescription="slide"
            aria-label={`${String(i + 1)} di ${String(count)}`}
            aria-hidden={i !== index}
          >
            {(i === index || i === (index + 1) % count || i === seen.previous) && (
              <Picture
                image={slide.image}
                sizes={sizes}
                fallback="large"
                eager={i === 0}
                fetchPriority={i === 0 ? 'high' : undefined}
                className={styles.image}
              />
            )}
            {slide.title !== '' && (
              <p className={styles.caption}>
                {slide.link !== '' && i === index ? (
                  <AppLink url={slide.link}>{slide.title}</AppLink>
                ) : (
                  slide.title
                )}
              </p>
            )}
          </div>
        ))}
      </div>
      {count > 1 && (
        <div className={styles.controls}>
          <button
            type="button"
            className={styles.control}
            onClick={() => {
              setPlaying((p) => !p);
            }}
          >
            {playing ? 'Pausa' : 'Avvia'}
            <span className="visually-hidden"> lo scorrimento automatico</span>
          </button>
          <button
            type="button"
            className={styles.control}
            onClick={() => {
              go(index - 1);
            }}
          >
            <span aria-hidden="true">‹</span>
            <span className="visually-hidden">Slide precedente</span>
          </button>
          <ol className={styles.dots}>
            {slides.map((slide, i) => (
              <li key={slide.media_id}>
                <button
                  type="button"
                  className={cx(styles.dot, i === index ? styles.dotActive : '')}
                  aria-current={i === index}
                  onClick={() => {
                    go(i);
                  }}
                >
                  <span className="visually-hidden">Slide {i + 1}</span>
                </button>
              </li>
            ))}
          </ol>
          <button
            type="button"
            className={styles.control}
            onClick={() => {
              go(index + 1);
            }}
          >
            <span aria-hidden="true">›</span>
            <span className="visually-hidden">Slide successiva</span>
          </button>
        </div>
      )}
    </section>
  );
}
