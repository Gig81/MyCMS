import { useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { sendJson, type Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';
import { cx } from '../../shared/cx';
import styles from '../admin.module.css';
import {
  Button,
  ConfirmButton,
  Notice,
  PageHeader,
  Pager,
  STATUS_LABELS,
  errorMessage,
  formatDateTime,
  useAction,
  useApi,
  useDebounced,
} from '../ui';

type Article = Schemas['AdminArticleSummary'];
type Category = Schemas['AdminCategory'];

/** Elenco degli articoli (A3): filtri, ordinamento, cestino, duplicazione. */
export function ArticlesPage() {
  const navigate = useNavigate();
  const [q, setQ] = useState('');
  const [category, setCategory] = useState('');
  const [status, setStatus] = useState('');
  const [sort, setSort] = useState('-updated_at');
  const [page, setPage] = useState(1);
  const [notice, setNotice] = useState<{ kind: 'ok' | 'error'; text: string } | null>(null);
  const query = useDebounced(q);

  const params = new URLSearchParams({ page: String(page), sort });
  if (query !== '') params.set('q', query);
  if (category !== '') params.set('category_id', category);
  if (status !== '') params.set('status', status);
  const list = useApi<{ data: Article[]; meta: Schemas['PageMeta'] }>(
    ['articles', params.toString()],
    `/api/admin/articles?${params.toString()}`,
  );
  const categories = useApi<{ data: Category[] }>(['categories'], '/api/admin/categories');

  const act = useAction(
    async ({
      action,
      id,
    }: {
      action: 'trash' | 'restore' | 'delete' | 'duplicate';
      id: number;
    }) => {
      if (action === 'trash') return sendJson('DELETE', `/api/admin/articles/${String(id)}`);
      if (action === 'delete')
        return sendJson('DELETE', `/api/admin/articles/${String(id)}?permanent=1`);
      return sendJson<Article>('POST', `/api/admin/articles/${String(id)}/${action}`);
    },
    ['articles'],
  );
  const run = (action: 'trash' | 'restore' | 'delete' | 'duplicate', article: Article) => {
    act.mutate(
      { action, id: article.id },
      {
        onSuccess: (result) => {
          const labels = {
            trash: 'spostato nel cestino',
            restore: 'ripristinato come bozza',
            delete: 'eliminato definitivamente',
            duplicate: 'duplicato',
          };
          setNotice({ kind: 'ok', text: `«${article.title}» ${labels[action]}.` });
          if (
            action === 'duplicate' &&
            typeof result === 'object' &&
            result !== null &&
            'id' in result
          ) {
            void navigate(`/admin/articoli/${String((result as Article).id)}`);
          }
        },
        onError: (error) => {
          setNotice({ kind: 'error', text: errorMessage(error) });
        },
      },
    );
  };

  return (
    <>
      <PageHeader
        title="Articoli"
        actions={
          <Link className={cx(styles.button, styles.primary)} to="/admin/articoli/nuovo">
            Nuovo articolo
          </Link>
        }
      />
      {notice !== null && <Notice kind={notice.kind}>{notice.text}</Notice>}
      <div className={styles.toolbar}>
        <input
          className={styles.input}
          style={{ maxWidth: '16rem' }}
          type="search"
          placeholder="Cerca nel titolo"
          aria-label="Cerca articoli"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
        />
        <select
          className={styles.select}
          style={{ maxWidth: '14rem' }}
          aria-label="Categoria"
          value={category}
          onChange={(e) => {
            setCategory(e.target.value);
            setPage(1);
          }}
        >
          <option value="">Tutte le categorie</option>
          {categories.data?.data.map((c) => (
            <option key={c.id} value={c.id}>
              {c.path.split('/').length > 1 ? '— '.repeat(c.path.split('/').length - 1) : ''}
              {c.title}
            </option>
          ))}
        </select>
        <select
          className={styles.select}
          style={{ maxWidth: '12rem' }}
          aria-label="Stato"
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
        >
          <option value="">Bozze e pubblicati</option>
          <option value="published">Pubblicati</option>
          <option value="draft">Bozze</option>
          <option value="trashed">Cestino</option>
        </select>
        <select
          className={styles.select}
          style={{ maxWidth: '14rem' }}
          aria-label="Ordinamento"
          value={sort}
          onChange={(e) => {
            setSort(e.target.value);
          }}
        >
          <option value="-updated_at">Ultima modifica</option>
          <option value="-published_at">Data di pubblicazione</option>
          <option value="title">Titolo</option>
          <option value="-hits">Visite</option>
        </select>
      </div>
      {list.isError && <Notice kind="error">{errorMessage(list.error)}</Notice>}
      {list.data !== undefined && (
        <>
          <div className={styles.tableWrap}>
            <table className={styles.table}>
              <thead>
                <tr>
                  <th scope="col">Titolo</th>
                  <th scope="col">Stato</th>
                  <th scope="col">Pubblicazione</th>
                  <th scope="col">Visite</th>
                  <th scope="col">Azioni</th>
                </tr>
              </thead>
              <tbody>
                {list.data.data.map((article) => (
                  <tr key={article.id}>
                    <td>
                      <Link to={`/admin/articoli/${String(article.id)}`}>{article.title}</Link>
                      {article.is_featured && <span className={styles.muted}> · in evidenza</span>}
                      {article.access === 'registered' && (
                        <span className={styles.muted}> · riservato</span>
                      )}
                      <br />
                      <span className={styles.muted}>
                        {categories.data?.data.find((c) => c.id === article.category_id)?.title}
                      </span>
                    </td>
                    <td>{STATUS_LABELS[article.status]}</td>
                    <td>{formatDateTime(article.published_at)}</td>
                    <td>{article.hits}</td>
                    <td>
                      <div className={styles.row}>
                        {article.status === 'trashed' ? (
                          <>
                            <Button
                              onClick={() => {
                                run('restore', article);
                              }}
                            >
                              Ripristina
                            </Button>
                            <ConfirmButton
                              label="Elimina"
                              question={`Eliminare definitivamente «${article.title}»?`}
                              onConfirm={() => {
                                run('delete', article);
                              }}
                            />
                          </>
                        ) : (
                          <>
                            <a
                              className={styles.button}
                              href={withBase(article.url)}
                              target="_blank"
                              rel="noopener"
                            >
                              Vedi
                            </a>
                            <Button
                              onClick={() => {
                                run('duplicate', article);
                              }}
                            >
                              Duplica
                            </Button>
                            <Button
                              variant="danger"
                              onClick={() => {
                                run('trash', article);
                              }}
                            >
                              Cestina
                            </Button>
                          </>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pager
            page={page}
            perPage={list.data.meta.per_page}
            total={list.data.meta.total}
            onChange={setPage}
          />
        </>
      )}
    </>
  );
}
