import { useState } from 'react';
import type { Schemas } from '../../shared/api';
import { useAuthActions, useSite } from '../data';
import { formatDate } from '../format';
import { AppLink } from './AppLink';
import { LoginForm } from './AuthForms';
import styles from './Layout.module.css';
import { Lightbox } from './Lightbox';
import { MediaPlayer } from './media/MediaPlayer';
import { Picture } from './Picture';
import { SocialIcon } from './SocialIcon';
import { RichHtml } from './RichHtml';

type Block = Schemas['PublicBlock'];
type SocialLink = Schemas['SocialLink'];
export type VisitData = Schemas['VisitResult'];

const NETWORK_NAMES: Record<SocialLink['network'], string> = {
  qrz: 'QRZ',
  eqsl: 'eQSL',
  facebook: 'Facebook',
  instagram: 'Instagram',
  linkedin: 'LinkedIn',
  github: 'GitHub',
  telegram: 'Telegram',
  other: 'Profilo',
};

/** Nome accessibile di un blocco senza titolo visibile. */
const TYPE_LABELS: Record<Block['type'], string> = {
  html: 'Testo',
  latest_articles: 'Ultimi articoli',
  login: 'Accesso',
  social_links: 'Profili',
  iframe: 'Contenuto incorporato',
  audio: 'Audio',
  video: 'Video',
  image: 'Immagine',
  gallery: 'Galleria',
  visit_counter: 'Visite',
};

/** Profili pubblici (P15, P18): icona + etichetta, rel="me noopener". */
export function SocialLinks({ links }: { links: SocialLink[] }) {
  if (links.length === 0) {
    return null;
  }
  return (
    <ul className={styles.social}>
      {links.map((link) => (
        <li key={link.url}>
          <AppLink url={link.url} me className={styles.socialLink}>
            <span aria-hidden="true" className={styles.socialIcon}>
              <SocialIcon network={link.network} />
            </span>
            {link.label !== '' ? link.label : NETWORK_NAMES[link.network]}
          </AppLink>
        </li>
      ))}
    </ul>
  );
}

function LoginBlock() {
  const site = useSite();
  const { logout } = useAuthActions();
  const user = site?.user ?? null;
  if (user === null) {
    return <LoginForm compact />;
  }
  return (
    <div>
      <p>
        Ciao, <strong>{user.display_name}</strong>.
      </p>
      <button type="button" className={styles.textButton} onClick={() => void logout()}>
        Esci
      </button>
    </div>
  );
}

const numberFormat = new Intl.NumberFormat('it-IT');

function countryName(code: string): string {
  try {
    return new Intl.DisplayNames(['it'], { type: 'region' }).of(code) ?? code;
  } catch {
    return code;
  }
}

/** Pannello discreto del contatore visite (P22): pagina, totale del sito e paesi principali. */
export function VisitCounter({
  config,
  visits,
}: {
  config: NonNullable<Block['visits']>;
  visits: VisitData | undefined;
}) {
  if (visits === undefined) {
    return <p className={styles.visitMuted}>…</p>;
  }
  const showCountries = config.show_countries && visits.countries.length > 0;
  const max = Math.max(1, ...visits.countries.map((c) => c.hits));
  return (
    <div className={styles.visits}>
      <dl className={styles.visitNumbers}>
        {config.show_page && visits.page !== null && (
          <div>
            <dt>Questa pagina</dt>
            <dd>{numberFormat.format(visits.page)}</dd>
          </div>
        )}
        {config.show_total && (
          <div>
            <dt>Visitatori del sito</dt>
            <dd>{numberFormat.format(visits.site)}</dd>
          </div>
        )}
      </dl>
      {showCountries && (
        <>
          <p className={styles.visitMuted}>Da dove arrivano</p>
          <ul className={styles.countries}>
            {visits.countries.map((country) => (
              <li key={country.country}>
                <span>{countryName(country.country)}</span>
                <meter min={0} max={max} value={country.hits} aria-hidden="true" />
                <span className={styles.visitMuted}>{numberFormat.format(country.hits)}</span>
              </li>
            ))}
          </ul>
          <p className={styles.attribution}>
            <a href="https://db-ip.com" target="_blank" rel="noopener">
              IP Geolocation by DB-IP
              <span className="visually-hidden"> (si apre in una nuova scheda)</span>
            </a>
          </p>
        </>
      )}
    </div>
  );
}

function Gallery({ images, title }: { images: Schemas['Image'][]; title: string }) {
  const [open, setOpen] = useState<number | null>(null);
  const photos = images.map((image) => ({
    id: image.id,
    media_id: image.id,
    caption: image.alt,
    image,
  }));
  return (
    <>
      <ul className={styles.gallery}>
        {images.map((image, i) => (
          <li key={image.id}>
            <button
              type="button"
              className={styles.galleryButton}
              onClick={() => {
                setOpen(i);
              }}
            >
              <Picture image={image} sizes="6rem" fallback="thumb" alt="" />
              <span className="visually-hidden">
                Apri l'immagine {i + 1} di {title}
                {image.alt !== '' ? `: ${image.alt}` : ''}
              </span>
            </button>
          </li>
        ))}
      </ul>
      {open !== null && (
        <Lightbox
          photos={photos}
          index={open}
          onChange={setOpen}
          onClose={() => {
            setOpen(null);
          }}
        />
      )}
    </>
  );
}

function BlockContent({ block, visits }: { block: Block; visits: VisitData | undefined }) {
  const site = useSite();
  const label = block.title !== '' ? block.title : TYPE_LABELS[block.type];
  switch (block.type) {
    case 'html':
      return <RichHtml html={block.content_html ?? ''} className="prose" />;
    case 'latest_articles':
      return (
        <ul className={styles.latest}>
          {(block.articles ?? []).map((article) => (
            <li key={article.id}>
              <AppLink url={article.url}>{article.title}</AppLink>
              {article.published_at !== null && (
                <time dateTime={article.published_at}>{formatDate(article.published_at)}</time>
              )}
            </li>
          ))}
        </ul>
      );
    case 'login':
      return <LoginBlock />;
    case 'social_links':
      return <SocialLinks links={site?.settings.social_links ?? []} />;
    case 'iframe':
      return block.iframe === undefined ? null : (
        <iframe
          className={styles.embed}
          src={block.iframe.url}
          title={label}
          height={block.iframe.height}
          loading="lazy"
          allowFullScreen
          referrerPolicy="strict-origin-when-cross-origin"
        />
      );
    case 'audio':
    case 'video':
      return block.media === undefined ? null : (
        <figure className={styles.mediaFigure}>
          <MediaPlayer
            kind={block.type}
            src={block.media.url}
            poster={block.media.poster}
            label={label}
          />
          {block.caption !== undefined && block.caption !== '' && (
            <figcaption>{block.caption}</figcaption>
          )}
        </figure>
      );
    case 'image': {
      if (block.image === undefined) return null;
      const picture = (
        <Picture
          image={block.image}
          sizes="(min-width: 56rem) 18rem, 90vw"
          className={styles.blockImage}
        />
      );
      return (
        <figure className={styles.mediaFigure}>
          {block.link !== undefined && block.link !== '' ? (
            <AppLink url={block.link}>{picture}</AppLink>
          ) : (
            picture
          )}
          {block.caption !== undefined && block.caption !== '' && (
            <figcaption>{block.caption}</figcaption>
          )}
        </figure>
      );
    }
    case 'gallery':
      return <Gallery images={block.images ?? []} title={label} />;
    case 'visit_counter':
      return block.visits === undefined ? null : (
        <VisitCounter config={block.visits} visits={visits} />
      );
    default:
      return null;
  }
}

/** Blocchi della sidebar o del footer (A11, A18, P18) e widget della colonna destra (P21). */
export function Blocks({ blocks, visits }: { blocks: Block[]; visits?: VisitData }) {
  return (
    <>
      {blocks.map((block) => {
        const headingId = `blocco-${String(block.id)}`;
        return (
          <section
            key={block.id}
            className={styles.block}
            aria-labelledby={block.show_title ? headingId : undefined}
            aria-label={
              block.show_title
                ? undefined
                : block.title !== ''
                  ? block.title
                  : TYPE_LABELS[block.type]
            }
          >
            {block.show_title && (
              <h2 id={headingId} className={styles.blockTitle}>
                {block.title}
              </h2>
            )}
            <BlockContent block={block} visits={visits} />
          </section>
        );
      })}
    </>
  );
}
