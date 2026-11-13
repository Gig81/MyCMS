import { Link, useLocation } from 'react-router';
import styles from './Layout.module.css';

interface Props {
  page: number;
  perPage: number;
  total: number;
}

/** Paginazione con ?page= (P4, P5, P7, P10), conservando gli altri parametri (es. ?q=). */
export function Pagination({ page, perPage, total }: Props) {
  const location = useLocation();
  const pages = Math.max(1, Math.ceil(total / perPage));
  if (pages <= 1) {
    return null;
  }
  const href = (target: number) => {
    const params = new URLSearchParams(location.search);
    if (target === 1) params.delete('page');
    else params.set('page', String(target));
    const query = params.toString();
    return `${location.pathname}${query === '' ? '' : `?${query}`}`;
  };
  const numbers = Array.from({ length: pages }, (_, i) => i + 1).filter(
    (n) => n === 1 || n === pages || Math.abs(n - page) <= 2,
  );

  return (
    <nav className={styles.pagination} aria-label="Pagine">
      {page > 1 && (
        <Link to={href(page - 1)} rel="prev">
          ‹ Precedente
        </Link>
      )}
      <ul>
        {numbers.map((n, i) => (
          <li key={n}>
            {i > 0 && n - (numbers[i - 1] ?? n) > 1 && <span aria-hidden="true">… </span>}
            {n === page ? (
              <span aria-current="page" className={styles.currentPage}>
                {n}
              </span>
            ) : (
              <Link to={href(n)} aria-label={`Pagina ${String(n)}`}>
                {n}
              </Link>
            )}
          </li>
        ))}
      </ul>
      {page < pages && (
        <Link to={href(page + 1)} rel="next">
          Successiva ›
        </Link>
      )}
    </nav>
  );
}
