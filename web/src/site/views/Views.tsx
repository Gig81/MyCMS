import { useEffect, useRef, useState } from 'react';
import { useSearchParams } from 'react-router';
import { sendJson, type Schemas } from '../../shared/api';
import { ArticleBlogList, ArticleMeta, ArticleTable } from '../components/ArticleList';
import {
  ChangePasswordForm,
  ForgotPasswordForm,
  LoginForm,
  ResetPasswordForm,
} from '../components/AuthForms';
import { ContactForm } from '../components/ContactForm';
import { SocialLinks } from '../components/Blocks';
import layout from '../components/Layout.module.css';
import { Lightbox } from '../components/Lightbox';
import { Pagination } from '../components/Pagination';
import { Picture } from '../components/Picture';
import { RichHtml } from '../components/RichHtml';
import { Slideshow } from '../components/Slideshow';
import { AppLink } from '../components/AppLink';
import { useSite } from '../data';
import { formatPlainDate } from '../format';
import styles from './Views.module.css';

type Article = Schemas['Article'];

/** Corpo dell'articolo (P6). Le visite si contano lato server, una per sessione. */
function ArticleBody({ article, heading = true }: { article: Article; heading?: boolean }) {
  const counted = useRef<number | null>(null);
  useEffect(() => {
    if (counted.current === article.id) {
      return;
    }
    counted.current = article.id;
    sendJson('POST', `/api/articles/${String(article.id)}/hit`).catch(() => undefined);
  }, [article.id]);

  return (
    <article>
      {heading && <h1>{article.title}</h1>}
      <ArticleMeta article={article} />
      <RichHtml html={article.intro_html + article.body_html} className="prose" />
    </article>
  );
}

export function HomeView({ data }: { data: Schemas['ResolvedHome']['data'] }) {
  const site = useSite();
  const slides = site?.settings.home_slides ?? [];
  return (
    <>
      <h1 className={data.article === null ? undefined : 'visually-hidden'}>
        {site?.settings.title}
      </h1>
      <Slideshow slides={slides} />
      {data.article !== null && (
        <>
          <h2 className={styles.homeTitle}>{data.article.title}</h2>
          <ArticleBody article={data.article} heading={false} />
        </>
      )}
    </>
  );
}

export function ArticleView({ data }: { data: Schemas['ResolvedArticle']['data'] }) {
  return <ArticleBody article={data.article} />;
}

export function CategoryView({ data }: { data: Schemas['ResolvedCategory']['data'] }) {
  return (
    <>
      <h1>{data.category.title}</h1>
      {data.category.description_html !== '' && (
        <RichHtml html={data.category.description_html} className="prose" />
      )}
      {data.children.length > 0 && (
        <nav aria-label="Sottocategorie" className={styles.children}>
          <ul>
            {data.children.map((child) => (
              <li key={child.id}>
                <AppLink url={child.url}>{child.title}</AppLink>
              </li>
            ))}
          </ul>
        </nav>
      )}
      {data.view === 'list' ? (
        <ArticleTable articles={data.articles} />
      ) : (
        <ArticleBlogList articles={data.articles} />
      )}
      <Pagination page={data.meta.page} perPage={data.meta.per_page} total={data.meta.total} />
    </>
  );
}

export function TagView({ data }: { data: Schemas['ResolvedTag']['data'] }) {
  return (
    <>
      <h1>
        <span className={layout.meta}>Tag</span> {data.tag.title}
      </h1>
      <ArticleBlogList articles={data.articles} />
      <Pagination page={data.meta.page} perPage={data.meta.per_page} total={data.meta.total} />
    </>
  );
}

export function SearchView({ data }: { data: Schemas['ResolvedSearch']['data'] }) {
  return (
    <>
      <h1>Cerca</h1>
      {data.query === '' ? (
        <p>Scrivi una o più parole (di almeno 3 lettere) nel campo di ricerca.</p>
      ) : (
        <p role="status">
          {data.meta.total === 0
            ? `Nessun risultato per «${data.query}».`
            : `${String(data.meta.total)} ${data.meta.total === 1 ? 'risultato' : 'risultati'} per «${data.query}».`}
        </p>
      )}
      {data.results.length > 0 && <ArticleBlogList articles={data.results} />}
      <Pagination page={data.meta.page} perPage={data.meta.per_page} total={data.meta.total} />
    </>
  );
}

export function AlbumIndexView({ data }: { data: Schemas['ResolvedAlbumIndex']['data'] }) {
  return (
    <>
      <h1>Album</h1>
      {data.albums.length === 0 ? (
        <p>Nessun album.</p>
      ) : (
        <ul className={styles.albumGrid}>
          {data.albums.map((album) => (
            <li key={album.id} className={styles.albumCard}>
              <AppLink url={album.url} className={styles.albumLink}>
                {album.cover !== null && (
                  <Picture
                    image={album.cover}
                    alt=""
                    sizes="(min-width: 60rem) 16rem, (min-width: 40rem) 45vw, 100vw"
                    fallback="thumb"
                    className={styles.cover}
                  />
                )}
                <span className={styles.albumTitle}>{album.title}</span>
              </AppLink>
              <span className={layout.meta}>
                {album.event_date !== null && (
                  <time dateTime={album.event_date}>{formatPlainDate(album.event_date)}</time>
                )}
                {album.event_date !== null && ' · '}
                {album.photo_count} foto
              </span>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}

export function AlbumView({ data }: { data: Schemas['ResolvedAlbum']['data'] }) {
  const { album } = data;
  const [open, setOpen] = useState<number | null>(null);
  return (
    <>
      <h1>{album.title}</h1>
      {album.event_date !== null && (
        <p className={layout.meta}>
          <time dateTime={album.event_date}>{formatPlainDate(album.event_date)}</time>
        </p>
      )}
      {album.description_html !== '' && (
        <RichHtml html={album.description_html} className="prose" />
      )}
      <ul className={styles.photoGrid}>
        {album.photos.map((photo, i) => (
          <li key={photo.id}>
            <button
              type="button"
              className={styles.photoButton}
              onClick={() => {
                setOpen(i);
              }}
            >
              <Picture
                image={photo.image}
                sizes="(min-width: 60rem) 12rem, (min-width: 40rem) 30vw, 45vw"
                fallback="thumb"
                className={styles.thumb}
              />
              <span className="visually-hidden">
                Apri la foto {i + 1}
                {photo.caption !== '' ? `: ${photo.caption}` : ''}
              </span>
            </button>
          </li>
        ))}
      </ul>
      {open !== null && (
        <Lightbox
          photos={album.photos}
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

export function ContactView({ data }: { data: Schemas['ResolvedContact']['data'] }) {
  return (
    <>
      <h1>{data.title}</h1>
      {data.intro_html !== '' && <RichHtml html={data.intro_html} className="prose" />}
      {data.social_links.length > 0 && (
        <section aria-labelledby="contatti-profili" className={styles.section}>
          <h2 id="contatti-profili">Dove trovarmi</h2>
          <SocialLinks links={data.social_links} />
        </section>
      )}
      <section aria-labelledby="contatti-form" className={styles.section}>
        <h2 id="contatti-form">Scrivimi</h2>
        <ContactForm privacyHtml={data.privacy_html} />
      </section>
    </>
  );
}

export function LoginView() {
  const site = useSite();
  const [forgot, setForgot] = useState(false);
  const user = site?.user ?? null;
  if (user !== null) {
    return (
      <>
        <h1>Accedi</h1>
        {user.must_change_password ? (
          <ChangePasswordForm />
        ) : (
          <p>Hai effettuato l&apos;accesso come {user.display_name}.</p>
        )}
      </>
    );
  }
  return (
    <>
      <h1>Accedi</h1>
      <LoginForm />
      <section className={styles.section} aria-labelledby="password-dimenticata">
        <h2 id="password-dimenticata">Password dimenticata?</h2>
        {forgot ? (
          <ForgotPasswordForm />
        ) : (
          <button
            type="button"
            className={layout.textButton}
            onClick={() => {
              setForgot(true);
            }}
          >
            Ricevi un link per reimpostarla
          </button>
        )}
      </section>
    </>
  );
}

export function PasswordResetView() {
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  return (
    <>
      <h1>Reimposta la password</h1>
      {/^[a-f0-9]{64}$/.test(token) ? (
        <ResetPasswordForm token={token} />
      ) : (
        <p>
          Il link non è valido. <AppLink url="/accedi">Richiedine uno nuovo</AppLink>.
        </p>
      )}
    </>
  );
}

export function ProblemView({ problem }: { problem: 'not-found' | 'login-required' | 'gone' }) {
  if (problem === 'login-required') {
    return (
      <>
        <h1>Accesso riservato</h1>
        <p>Questo contenuto è riservato agli utenti registrati: accedi per continuare.</p>
        <LoginForm />
      </>
    );
  }
  return (
    <>
      <h1>{problem === 'gone' ? 'Pagina rimossa' : 'Pagina non trovata'}</h1>
      <p>
        {problem === 'gone'
          ? 'Questa pagina non è più disponibile.'
          : 'La pagina richiesta non esiste o è stata spostata.'}
      </p>
      <p>
        Torna alla <AppLink url="/">home</AppLink> oppure usa la ricerca.
      </p>
    </>
  );
}
