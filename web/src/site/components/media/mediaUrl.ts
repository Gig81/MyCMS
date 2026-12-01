import { withBase } from '../../../shared/basePath';
import { isExternal } from '../../format';

/** URL di un file audio/video: esterno così com'è, altrimenti sotto il prefisso di installazione. */
export function resolveMediaUrl(url: string): string {
  if (isExternal(url)) return url;
  return withBase(url.startsWith('/') ? url : `/${url}`);
}
