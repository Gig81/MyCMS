import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { isExternal } from '../format';

interface Props {
  url: string;
  children: ReactNode;
  className?: string;
  /** Link verso profili esterni dell'autore (P15): rel="me". */
  me?: boolean;
}

/**
 * Link a un URL delle API: interno ("/moto/viaggi", gestito dal router sotto il prefisso) oppure
 * esterno (nuova scheda con rel="noopener", P12).
 */
export function AppLink({ url, children, className, me = false }: Props) {
  if (isExternal(url)) {
    return (
      <a href={url} className={className} target="_blank" rel={me ? 'me noopener' : 'noopener'}>
        {children}
        <span className="visually-hidden"> (si apre in una nuova scheda)</span>
      </a>
    );
  }
  return (
    <Link to={url} className={className}>
      {children}
    </Link>
  );
}
