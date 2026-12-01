/**
 * Player audio/video (P19) costruito con Video.js 10 (Apache-2.0, https://videojs.org). Questo modulo
 * è caricato solo dove serve un player (MediaPlayer.tsx), così non pesa sul JS iniziale del sito (§9.2).
 *
 * Skin propria fatta con i componenti di Video.js: play/pausa, "Stop" (pausa e ritorno all'inizio),
 * "Ripeti" (pulsante a due stati, aria-pressed), barra di avanzamento, tempo, volume e, per i video,
 * schermo intero. Etichette e annunci in italiano dal pacchetto di lingua di Video.js (lang="it" della
 * pagina). Nessuna risorsa esterna e nessuno stile inline nel markup: la CSP resta quella di §9.1.
 */
import {
  Container,
  ErrorDialog,
  FullscreenButton,
  Hotkey,
  MuteButton,
  PlayButton,
  StatusAnnouncer,
  Time,
  TimeSlider,
  VolumeSlider,
  createPlayer,
  isMediaPauseCapable,
  isMediaSeekCapable,
  useMedia,
} from '@videojs/react';
import { Audio, audioFeatures } from '@videojs/react/audio';
import { I18nProvider } from '@videojs/react/i18n';
import {
  FullscreenEnterIcon,
  FullscreenExitIcon,
  PauseIcon,
  PlayIcon,
  VolumeHighIcon,
  VolumeLowIcon,
  VolumeOffIcon,
} from '@videojs/react/icons/neutral';
import { Video, videoFeatures } from '@videojs/react/video';
import { useEffect, useState, type ReactNode } from 'react';
import { cx } from '../../../shared/cx';
import styles from './VideoJsPlayer.module.css';

const AudioPlayerRoot = createPlayer({ features: audioFeatures }).Player;
const VideoPlayerRoot = createPlayer({ features: videoFeatures }).Player;

export interface PlayerProps {
  kind: 'audio' | 'video';
  /** URL già risolto (sotto il prefisso di installazione o https esterno). */
  src: string;
  poster?: string | null;
  /** Nome accessibile del player. */
  label: string;
  /** Attributo loop iniziale (dai contenuti HTML). */
  loop?: boolean;
}

function StopIcon() {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <rect x="6" y="6" width="12" height="12" rx="1.5" />
    </svg>
  );
}

function LoopIcon() {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <path d="M7 7h10v3l4-4-4-4v3H5v6h2V7zm10 10H7v-3l-4 4 4 4v-3h12v-6h-2v4z" />
    </svg>
  );
}

type Media = ReturnType<typeof useMedia>;

/** Pausa e ritorno all'inizio (fuori dal componente: il media non è stato di React). */
function stop(media: Media): void {
  if (isMediaPauseCapable(media)) media.pause();
  if (isMediaSeekCapable(media)) media.currentTime = 0;
}

function applyLoop(media: Media, loop: boolean): void {
  if (isMediaSeekCapable(media)) media.loop = loop;
}

/** "Stop": mette in pausa e torna all'inizio. */
function StopButton() {
  const media = useMedia();
  return (
    <button
      type="button"
      className={styles.button}
      aria-label="Stop"
      title="Stop"
      disabled={media === null}
      onClick={() => {
        stop(media);
      }}
    >
      <StopIcon />
    </button>
  );
}

/** "Ripeti": attiva o disattiva la riproduzione continua (attributo loop del media). */
function LoopButton({ initial }: { initial: boolean }) {
  const media = useMedia();
  const [loop, setLoop] = useState(initial);
  useEffect(() => {
    applyLoop(media, loop);
  }, [media, loop]);
  return (
    <button
      type="button"
      className={cx(styles.button, loop && styles.pressed)}
      aria-label="Ripeti"
      title="Ripeti"
      aria-pressed={loop}
      disabled={media === null}
      onClick={() => {
        setLoop((value) => !value);
      }}
    >
      <LoopIcon />
    </button>
  );
}

function Skin({
  kind,
  label,
  loop,
  children,
}: {
  kind: PlayerProps['kind'];
  label: string;
  loop: boolean;
  children: ReactNode;
}) {
  return (
    <Container
      className={cx(styles.player, kind === 'video' ? styles.video : styles.audio)}
      aria-label={label}
    >
      {children}
      <div className={styles.controls}>
        <TimeSlider.Root className={styles.timeSlider}>
          <TimeSlider.Track className={styles.track}>
            <TimeSlider.Buffer className={styles.buffer} />
            <TimeSlider.Fill className={styles.fill} />
          </TimeSlider.Track>
          <TimeSlider.Thumb className={styles.thumb} />
        </TimeSlider.Root>
        <div className={styles.group} role="group" aria-label="Comandi di riproduzione">
          <PlayButton
            className={styles.button}
            render={(props, state) => (
              <button {...props}>{state.paused ? <PlayIcon /> : <PauseIcon />}</button>
            )}
          />
          <StopButton />
          <LoopButton initial={loop} />
          <Time.Group className={styles.time}>
            <Time.Value type="current" />
            <Time.Separator />
            <Time.Value type="duration" />
          </Time.Group>
          <span className={styles.spacer} />
          <MuteButton
            className={styles.button}
            render={(props, state) => (
              <button {...props}>
                {state.muted || state.volumeLevel === 'off' ? (
                  <VolumeOffIcon />
                ) : state.volumeLevel === 'low' ? (
                  <VolumeLowIcon />
                ) : (
                  <VolumeHighIcon />
                )}
              </button>
            )}
          />
          <VolumeSlider.Root className={styles.volumeSlider}>
            <VolumeSlider.Track className={styles.track}>
              <VolumeSlider.Fill className={styles.fill} />
            </VolumeSlider.Track>
            <VolumeSlider.Thumb className={styles.thumb} />
          </VolumeSlider.Root>
          {kind === 'video' && (
            <FullscreenButton
              className={styles.button}
              render={(props, state) => (
                <button {...props}>
                  {state.fullscreen ? <FullscreenExitIcon /> : <FullscreenEnterIcon />}
                </button>
              )}
            />
          )}
        </div>
      </div>
      <Hotkey keys="Space" action="togglePaused" />
      <Hotkey keys="k" action="togglePaused" />
      <Hotkey keys="m" action="toggleMuted" />
      <Hotkey keys="ArrowLeft" action="seekStep" value={-5} />
      <Hotkey keys="ArrowRight" action="seekStep" value={5} />
      {kind === 'video' && <Hotkey keys="f" action="toggleFullscreen" />}
      <StatusAnnouncer />
      <ErrorDialog.Root>
        <ErrorDialog.Popup className={styles.error}>
          <ErrorDialog.Title />
          <ErrorDialog.Description />
          <ErrorDialog.Close className={styles.button} />
        </ErrorDialog.Popup>
      </ErrorDialog.Root>
    </Container>
  );
}

export default function VideoJsPlayer({ kind, src, poster, label, loop = false }: PlayerProps) {
  if (kind === 'video') {
    return (
      <I18nProvider>
        <VideoPlayerRoot>
          <Skin kind="video" label={label} loop={loop}>
            <Video
              src={src}
              poster={poster ?? undefined}
              playsInline
              preload="metadata"
              className={styles.media}
            />
          </Skin>
        </VideoPlayerRoot>
      </I18nProvider>
    );
  }
  return (
    <I18nProvider>
      <AudioPlayerRoot>
        <Skin kind="audio" label={label} loop={loop}>
          <Audio src={src} preload="metadata" />
        </Skin>
      </AudioPlayerRoot>
    </I18nProvider>
  );
}
