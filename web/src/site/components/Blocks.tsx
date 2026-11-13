import type { Schemas } from '../../shared/api';
import { useAuthActions, useSite } from '../data';
import { formatDate } from '../format';
import { AppLink } from './AppLink';
import { LoginForm } from './AuthForms';
import styles from './Layout.module.css';
import { RichHtml } from './RichHtml';

type Block = Schemas['PublicBlock'];
type SocialLink = Schemas['SocialLink'];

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
              {NETWORK_NAMES[link.network].slice(0, 2)}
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

/** Blocchi della sidebar o del footer (A11, P18). */
export function Blocks({ blocks, socialLinks }: { blocks: Block[]; socialLinks: SocialLink[] }) {
  return (
    <>
      {blocks.map((block) => {
        const headingId = `blocco-${String(block.id)}`;
        return (
          <section
            key={block.id}
            className={styles.block}
            aria-labelledby={block.show_title ? headingId : undefined}
            aria-label={block.show_title ? undefined : block.title}
          >
            {block.show_title && (
              <h2 id={headingId} className={styles.blockTitle}>
                {block.title}
              </h2>
            )}
            {block.type === 'html' && (
              <RichHtml html={block.content_html ?? ''} className="prose" />
            )}
            {block.type === 'latest_articles' && (
              <ul className={styles.latest}>
                {(block.articles ?? []).map((article) => (
                  <li key={article.id}>
                    <AppLink url={article.url}>{article.title}</AppLink>
                    {article.published_at !== null && (
                      <time dateTime={article.published_at}>
                        {formatDate(article.published_at)}
                      </time>
                    )}
                  </li>
                ))}
              </ul>
            )}
            {block.type === 'login' && <LoginBlock />}
            {block.type === 'social_links' && <SocialLinks links={socialLinks} />}
          </section>
        );
      })}
    </>
  );
}
