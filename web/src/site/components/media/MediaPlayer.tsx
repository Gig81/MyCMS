import { Component, lazy, Suspense, type ReactNode } from 'react';
import { resolveMediaUrl } from './mediaUrl';
import type { PlayerProps } from './VideoJsPlayer';

/** Video.js si carica in un chunk separato solo quando una pagina contiene un player (§9.2). */
const VideoJsPlayer = lazy(() => import('./VideoJsPlayer'));

interface Props {
  kind: 'audio' | 'video';
  /** "/media/..." (media library), "media/..." (contenuti HTML) o URL https esterno. */
  src: string;
  poster?: string | null;
  /** Nome accessibile del player. */
  label: string;
  loop?: boolean;
  className?: string;
}

/** Player nativo del browser: mentre Video.js si carica o se il caricamento fallisce. */
function NativePlayer({ kind, src, poster, label, loop }: PlayerProps) {
  return kind === 'video' ? (
    <video
      controls
      preload="metadata"
      playsInline
      src={src}
      poster={poster ?? undefined}
      aria-label={label}
      loop={loop}
    />
  ) : (
    <audio controls preload="metadata" src={src} aria-label={label} loop={loop} />
  );
}

class Fallback extends Component<
  { fallback: ReactNode; children: ReactNode },
  { failed: boolean }
> {
  override state = { failed: false };

  static getDerivedStateFromError(): { failed: boolean } {
    return { failed: true };
  }

  override render() {
    return this.state.failed ? this.props.fallback : this.props.children;
  }
}

/** Player audio o video (P19) con play, pausa, stop, ripeti, barra di avanzamento, tempo e volume. */
export function MediaPlayer({ kind, src, poster, label, loop = false, className }: Props) {
  const props: PlayerProps = {
    kind,
    src: resolveMediaUrl(src),
    poster: poster === undefined || poster === null ? null : resolveMediaUrl(poster),
    label,
    loop,
  };
  const native = <NativePlayer {...props} />;
  return (
    <div className={className}>
      <Fallback fallback={native}>
        <Suspense fallback={native}>
          <VideoJsPlayer {...props} />
        </Suspense>
      </Fallback>
    </div>
  );
}
