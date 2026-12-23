import type { Schemas } from '../../shared/api';
import { cx } from '../../shared/cx';
import { formatDate } from '../format';
import { AppLink } from './AppLink';
import styles from './Layout.module.css';
import { RichHtml } from './RichHtml';

type Summary = Schemas['ArticleSummary'];

/** Data, categoria e tag di un articolo. */
export function ArticleMeta({ article }: { article: Summary }) {
  return (
    <p className={styles.meta}>
      {article.published_at !== null && (
        <time dateTime={article.published_at}>{formatDate(article.published_at)}</time>
      )}
      {article.category !== null && (
        <>
          {' · '}
          <AppLink url={article.category.url}>{article.category.title}</AppLink>
        </>
      )}
      {article.tags.length > 0 && (
        <>
          {' · '}
          <span className="visually-hidden">Tag: </span>
          {article.tags.map((tag, i) => (
            <span key={tag.id}>
              {i > 0 && ', '}
              <AppLink url={tag.url} className={styles.tag}>
                #{tag.title}
              </AppLink>
            </span>
          ))}
        </>
      )}
    </p>
  );
}

/** Elenco "blog" (P4, P7): introduzione e "Leggi tutto" se c'è un corpo; in evidenza in cima. */
export function ArticleBlogList({ articles }: { articles: (Summary & { excerpt?: string })[] }) {
  if (articles.length === 0) {
    return <p>Nessun articolo.</p>;
  }
  return (
    <div className={styles.articleList}>
      {articles.map((article) => (
        <article
          key={article.id}
          className={cx(styles.card, article.is_featured ? styles.featured : '')}
        >
          <h2 className={styles.cardTitle}>
            <AppLink url={article.url}>{article.title}</AppLink>
          </h2>
          <ArticleMeta article={article} />
          {article.excerpt !== undefined ? (
            <p>{article.excerpt}</p>
          ) : (
            <RichHtml html={article.intro_html} className="prose" />
          )}
          {article.excerpt === undefined && article.has_more && (
            <p>
              <AppLink url={article.url} className={styles.more}>
                Leggi tutto<span className="visually-hidden">: {article.title}</span>
                <span aria-hidden="true">→</span>
              </AppLink>
            </p>
          )}
        </article>
      ))}
    </div>
  );
}

/** Elenco tabellare (P5): titolo, data e visite. */
export function ArticleTable({ articles }: { articles: Summary[] }) {
  if (articles.length === 0) {
    return <p>Nessun articolo.</p>;
  }
  return (
    <div className={styles.tableWrapper}>
      <table className={styles.table}>
        <thead>
          <tr>
            <th scope="col">Titolo</th>
            <th scope="col">Data</th>
            <th scope="col">Visite</th>
          </tr>
        </thead>
        <tbody>
          {articles.map((article) => (
            <tr key={article.id}>
              <td>
                <AppLink url={article.url}>{article.title}</AppLink>
                {article.is_featured && <span className={styles.badge}>In evidenza</span>}
              </td>
              <td>
                {article.published_at !== null && (
                  <time dateTime={article.published_at}>{formatDate(article.published_at)}</time>
                )}
              </td>
              <td>{article.hits}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
