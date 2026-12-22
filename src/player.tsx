import {
  createContext,
  useContext,
  useEffect,
  useEffectEvent,
  useLayoutEffect,
  useRef,
  useState,
  type CSSProperties,
  type ReactNode,
} from "react";
import {
  Pause,
  Play,
  Volume2,
  X,
  RadioTower,
  Square,
  RefreshCw,
  Eye,
} from "lucide-react";
import { listenToRemoteMetadata } from "./remoteMetadata";
import { listenToMetadata, type NowPlaying } from "./metadata";
import { FavoriteButton } from "./favorites";
import { Link } from "react-router-dom";
import { imageSrcSet, radioPath, type Radio } from "./domain";
import { PlaybackDiagnosticPanel } from "./diagnostics/PlaybackDiagnosticPanel";
import {
  attachAudio,
  observePlayerCode,
  recordOperation,
  recordPlayRejection,
} from "./diagnostics/playbackDiagnostic";

type PlaybackClock = { elapsed: number; startedAt: number | null };
const idleClock: PlaybackClock = { elapsed: 0, startedAt: null };

type Playback = "loading" | "playing" | "paused" | "blocked" | "error";
type PlayerState = {
  mainVisible: boolean;
  setMainVisible: (visible: boolean) => void;
  radio?: Radio;
  status: Playback;
  metadata?: NowPlaying;
  toggle: (radio: Radio) => void;
  clock: PlaybackClock;
  enterRadio: (radio: Radio) => void;
  reconnect: (radio: Radio) => void;
  stop: () => void;
  pause: () => void;
  volume: number;
  changeVolume: (value: number) => void;
};
const Player = createContext<PlayerState | null>(null);

export function PlayerProvider({ children }: { children: ReactNode }) {
  const audio = useRef<HTMLAudioElement>(null);
  const generation = useRef(0);
  const selected = useRef<Radio>(undefined);
  const nextPoll = useRef(new Map<string, number>());
  const [radio, setRadio] = useState<Radio>();
  const [status, setStatus] = useState<Playback>("paused");
  const [clock, setClock] = useState(idleClock);
  function transition(next: Playback, reset = false) {
    const now = performance.now();
    setStatus(next);
    setClock((previous) => {
      if (reset) return idleClock;
      if (next === "playing")
        return previous.startedAt === null
          ? { ...previous, startedAt: now }
          : previous;
      return previous.startedAt === null
        ? previous
        : {
            elapsed: previous.elapsed + now - previous.startedAt,
            startedAt: null,
          };
    });
  }
  const [volume, setVolume] = useState(1);
  const [mainVisible, setMainVisible] = useState(false);
  const [metadata, setMetadata] = useState<NowPlaying>();
  const stopMetadata = useRef<() => void>(null);
  const detachDiagnostic = useRef<() => void>(undefined);
  useLayoutEffect(() => {
    const element = audio.current;
    if (element) detachDiagnostic.current = attachAudio(element, () => selected.current);
  }, []);
  function clearMetadata() {
    stopMetadata.current?.();
    stopMetadata.current = null;
    setMetadata(undefined);
  }
  useEffect(() => {
    const element = audio.current;
    return () => {
      try {
        observePlayerCode("provider-cleanup", () => {
          stopMetadata.current?.();
          if (element) recordOperation("pause", "provider-cleanup", "provider-cleanup");
          element?.pause();
          if (element) recordOperation("clear-source", "provider-cleanup", "provider-cleanup");
          element?.removeAttribute("src");
          if (element) recordOperation("load", "provider-cleanup", "provider-cleanup");
          element?.load();
        });
      } finally {
        detachDiagnostic.current?.();
      }
    };
  }, []);
  function play(next: Radio, automatic = false, reconnect = false) {
    const origin = automatic ? "radio-route" : reconnect ? "reconnect-button" : "play-toggle";
    observePlayerCode(origin, () => requestPlayback(next, automatic, reconnect, origin));
  }
  function requestPlayback(next: Radio, automatic: boolean, reconnect: boolean, origin: string) {
    const element = audio.current;
    if (!element) return;
    const sameSource =
      selected.current?.id === next.id &&
      selected.current.streamUrl === next.streamUrl;
    if (sameSource && !element.paused && automatic) {
      selected.current = next;
      setRadio(next);
      return;
    }
    const ticket = ++generation.current;
    clearMetadata();
    if (!reconnect && sameSource && !element.paused) {
      recordOperation("pause", "user-pause", origin, undefined, ticket);
      element.pause();
      transition("paused");
      return;
    }
    const reason = reconnect ? "manual-reconnect" :
      !sameSource && selected.current ? "station-change" :
      element.error && sameSource ? "source-recovery" :
      automatic ? "route-autoplay" : "manual";
    if (reconnect || !sameSource || element.error) {
      recordOperation("pause", reason, origin, undefined, ticket);
      element.pause();
      recordOperation("set-source", reason, origin, next, ticket);
      element.src = next.streamUrl;
      if (reconnect) {
        recordOperation("load", reason, origin, undefined, ticket);
        element.load();
      }
    }
    selected.current = next;
    setRadio(next);
    transition("loading", reconnect || !sameSource);
    recordOperation("play", reason, origin, undefined, ticket);
    void element.play().catch((error: unknown) => {
      recordPlayRejection(error, ticket, ticket !== generation.current);
      if (ticket !== generation.current) return;
      transition(
        error instanceof DOMException && error.name === "NotAllowedError"
          ? "blocked"
          : "error",
      );
      clearMetadata();
    });
  }
  function stop() {
    observePlayerCode("stop-controls", () => {
      ++generation.current;
      clearMetadata();
      if (audio.current) recordOperation("pause", "user-stop", "stop-controls");
      audio.current?.pause();
      if (audio.current) recordOperation("clear-source", "user-stop", "stop-controls");
      audio.current?.removeAttribute("src");
      if (audio.current) recordOperation("load", "user-stop", "stop-controls");
      audio.current?.load();
      selected.current = undefined;
      setRadio(undefined);
      transition("paused", true);
    });
  }
  return (
    <Player.Provider
      value={{
        mainVisible,
        setMainVisible,
        radio,
        status,
        metadata,
        toggle: (next) => play(next),
        clock,
        enterRadio: (next) => {
          if (next.streamUrl) play(next, true);
        },
        reconnect: (next) => play(next, false, true),
        stop,
        pause: () => {
          observePlayerCode("external-content", () => {
            const element = audio.current;
            if (!element || element.paused) return;
            ++generation.current;
            recordOperation("pause", "external-pause", "external-content");
            element.pause();
            clearMetadata();
            transition("paused");
          });
        },
        volume,
        changeVolume: (value) => {
          if (audio.current) audio.current.volume = value;
        },
      }}
    >
      <audio
        ref={audio}
        preload="none"
        onVolumeChange={(event) => setVolume(event.currentTarget.volume)}
        onPlaying={() => {
          const element = audio.current;
          const current = selected.current;
          if (
            !element ||
            element.paused ||
            !current ||
            element.readyState < HTMLMediaElement.HAVE_FUTURE_DATA
          )
            return;
          transition("playing");
          if (stopMetadata.current) return;
          let active = true;
          let native: NowPlaying | undefined;
          let remote: NowPlaying | undefined;
          const publish = () => {
            if (active) setMetadata(remote ?? native);
          };
          const stopNative = observePlayerCode("native-metadata", () => listenToMetadata(element, (value) => {
            native = value;
            publish();
          }));
          const stopRemote = observePlayerCode("remote-metadata", () => listenToRemoteMetadata(
            current,
            nextPoll.current,
            (value) => {
              remote = value;
              publish();
            },
          ));
          stopMetadata.current = () => {
            active = false;
            stopRemote();
            stopNative();
          };
        }}
        onWaiting={() => {
          if (audio.current && !audio.current.paused) {
            clearMetadata();
            transition("loading");
          }
        }}
        onEnded={() => {
          if (audio.current?.ended) {
            clearMetadata();
            transition("paused", true);
          }
        }}
        onPause={() => {
          if (audio.current?.paused && status !== "blocked") {
            clearMetadata();
            transition(audio.current.error ? "error" : "paused");
          }
        }}
        onError={() => {
          if (selected.current && audio.current?.error) {
            clearMetadata();
            transition("error");
          }
        }}
      />
      {children}
      <PlaybackDiagnosticPanel />
    </Player.Provider>
  );
}

export function usePauseRadio() {
  return useContext(Player)?.pause;
}

export function useRadioRoutePlayback(radio?: Radio) {
  const player = useContext(Player)!;
  const enter = useEffectEvent(() => {
    if (radio) player.enterRadio(radio);
  });
  const id = radio?.id;
  const slug = radio?.slug;
  const streamUrl = radio?.streamUrl;
  useEffect(() => {
    enter();
  }, [id, slug, streamUrl]);
}

export function PlayButton({
  radio,
  compact = false,
}: {
  radio: Radio;
  compact?: boolean;
}) {
  const player = useContext(Player)!;
  const active =
    player.radio?.id === radio.id &&
    ["loading", "playing"].includes(player.status);
  return (
    <button
      className={compact ? "play-icon" : "button primary"}
      type="button"
      onClick={() => player.toggle(radio)}
      disabled={!radio.streamUrl}
      aria-label={(active ? "Pausar " : "Ouvir ") + radio.name}
    >
      {active ? <Pause size={20} /> : <Play size={20} />}
      {!compact && (active ? "Pausar" : "Ouvir Rádio")}
    </button>
  );
}

const playbackMessage: Record<Playback, string> = {
  loading: "Conectando…",
  playing: "Reproduzindo ao vivo",
  paused: "Pausado",
  blocked: "Pressione Play para ouvir.",
  error: "Stream indisponível. Tente novamente.",
};

function VolumeControl({
  volume,
  changeVolume,
}: Pick<PlayerState, "volume" | "changeVolume">) {
  return (
    <label className="volume">
      <Volume2 size={20} aria-hidden="true" />
      <input
        type="range"
        min="0"
        max="1"
        step=".01"
        value={volume}
        aria-label="Volume"
        onChange={(event) => changeVolume(Number(event.target.value))}
      />
    </label>
  );
}

export function RadioReconnectButton({ radio }: { radio: Radio }) {
  const player = useContext(Player)!;
  return (
    <button
      type="button"
      className="button secondary"
      disabled={!radio.streamUrl}
      onClick={() => player.reconnect(radio)}
    >
      <RefreshCw size={18} aria-hidden="true" />
      Recarregar
    </button>
  );
}

export function IntegratedPlayer({
  radio,
  visits,
}: {
  radio: Radio;
  visits?: number;
}) {
  const player = useContext(Player)!;
  const panel = useRef<HTMLElement>(null);
  const { setMainVisible } = player;

  useEffect(() => {
    const element = panel.current;
    if (!element) return;
    const observer = new IntersectionObserver(
      ([entry]) => setMainVisible(entry.isIntersecting),
      {
        rootMargin:
          "-" +
          Math.ceil(
            document.querySelector(".site-header")?.getBoundingClientRect()
              .height ?? 80,
          ) +
          "px 0px 0px 0px",
      },
    );
    observer.observe(element);
    return () => {
      observer.disconnect();
      setMainVisible(false);
    };
  }, [setMainVisible]);

  const current = player.radio?.id === radio.id;
  const playing = current && player.status === "playing";
  const active = current && (playing || player.status === "loading");
  const metadata = current ? player.metadata : undefined;

  const [failedArtwork, setFailedArtwork] = useState("");
  const [failedLogo, setFailedLogo] = useState("");

  const artwork =
    metadata?.artwork && metadata.artwork !== failedArtwork
      ? metadata.artwork
      : undefined;

  const source =
    artwork ?? (radio.image.url !== failedLogo ? radio.image.url : undefined);
  const variants = radio.image.variants;
  const logoSrcSet = artwork ? undefined : imageSrcSet(variants, [192, 256, 384, 512]);

  const track = [metadata?.artist, metadata?.title].filter(Boolean).join(" - ");

  const clock = current ? player.clock : idleClock;

  return (
    <section
      ref={panel}
      aria-label="Player da Rádio"
      className="overflow-hidden rounded-[26px] border border-white/10 bg-[#111013]/85 backdrop-blur-sm text-white shadow-[0_18px_50px_#22172526]"
    >
      <div className="grid items-center gap-6 p-5 sm:p-8 lg:grid-cols-[minmax(0,0.38fr)_minmax(0,1fr)_auto] lg:gap-10 lg:p-10">
        <div className="mx-auto grid aspect-square w-full max-w-[180px] sm:max-w-[240px] place-items-center overflow-hidden rounded-2xl border border-white/15 bg-black/20 lg:max-w-[300px]">
          {source ? (
            <img
              src={source}
              srcSet={logoSrcSet}
              sizes={logoSrcSet ? "(max-width: 639px) 180px, (max-width: 1023px) 240px, min(calc(25vw - 85px), 240px)" : undefined}
              alt={artwork ? "Capa da música" : radio.image.alt || radio.name}
              className="h-full w-full object-contain"
              referrerPolicy="no-referrer"
              onError={() =>
                artwork
                  ? setFailedArtwork(artwork)
                  : setFailedLogo(radio.image.url)
              }
            />
          ) : (
            <RadioTower size={56} aria-hidden="true" />
          )}
        </div>

        <div className="min-w-0 text-center lg:text-left">
          <span
            role="status"
            className="inline-flex items-center gap-2 rounded-full bg-[#e00018] px-4 py-1.5 text-sm font-bold"
          >
            <span className="size-2 rounded-full bg-white" aria-hidden="true" />
            {playing
              ? "Ao vivo"
              : current
                ? playbackMessage[player.status]
                : "Ouvir rádio"}
          </span>

          <p className="station-player-title mt-4 break-words leading-tight font-extrabold italic tracking-tight">
            {radio.name}
          </p>

          <Link
            className="mt-3 inline-block text-sm font-semibold tracking-widest text-[#ffd1db] uppercase hover:underline"
            to={
              "/radios/?" +
              new URLSearchParams({
                category: radio.category.slug,
              })
            }
          >
            {radio.category.name}
          </Link>

          <p className="mt-5 break-words text-base leading-relaxed text-white/90">
            <strong>Tocando agora:</strong> {track || radio.name}
          </p>
        </div>

        <div
          className="integrated-equalizer mx-auto flex"
          data-playing={playing}
          aria-hidden="true"
        >
          {/* Envelope e tempos do slider da A7 Sertanejo Universitário FM. */}
          {Array.from({ length: 20 }, (_, index) => (
            <i
              key={index}
              style={{
                "--equalizer-peak": 10 + ((index * 7) % 30),
                animationDuration: `${0.8 + (index % 4) * 0.1}s`,
                animationDelay: `${index * 0.05}s`,
              } as CSSProperties}
            />
          ))}
        </div>
      </div>

      <div className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-4 border-t border-white/15 bg-white/5 p-5 sm:px-8 lg:flex lg:gap-6 lg:px-10">
        <button
          type="button"
          disabled={!radio.streamUrl}
          onClick={() => player.toggle(radio)}
          aria-label={(active ? "Pausar " : "Ouvir ") + radio.name}
          className="grid size-16 shrink-0 place-items-center rounded-full bg-[#e00018] text-white transition-colors hover:bg-[#b61932] disabled:opacity-50 sm:size-20"
        >
          {active ? (
            <Pause size={32} fill="currentColor" />
          ) : (
            <Play size={32} fill="currentColor" />
          )}
        </button>

        <div className="flex min-w-0 items-center gap-3 lg:w-52 lg:shrink-0">
          <Volume2 size={22} aria-hidden="true" className="shrink-0" />
          <input
            className="w-full min-w-0"
            type="range"
            min="0"
            max="1"
            step=".01"
            value={player.volume}
            aria-label="Volume"
            onChange={(event) =>
              player.changeVolume(Number(event.target.value))
            }
          />
        </div>

        <div
          className="integrated-session col-span-full flex min-w-0 flex-1 items-center gap-3"
          data-playing={playing}
        >
          <SessionProgress clock={clock} playing={playing} />

          {current && (
            <button
              type="button"
              className="icon-button shrink-0"
              aria-label="Parar reprodução"
              onClick={player.stop}
            >
              <Square size={17} />
            </button>
          )}

          {visits !== undefined && (
            <span
              className="inline-flex shrink-0 items-center gap-2 text-sm"
              aria-label={visits + (visits === 1 ? " visita" : " visitas")}
            >
              <Eye size={18} aria-hidden="true" />
              {visits}
            </span>
          )}
        </div>
      </div>
    </section>
  );
}

function NowPlayingInfo({
  radio,
  metadata,
  link = false,
}: {
  radio: Radio;
  metadata?: NowPlaying;
  link?: boolean;
}) {
  const [failed, setFailed] = useState("");
  const artwork = metadata?.artwork !== failed ? metadata?.artwork : undefined;
  const variants = radio.image.variants;
  const source = artwork ?? variants?.[64] ?? radio.image.url;
  const logoSrcSet = artwork ? undefined : imageSrcSet(variants, [64, 128]);
  const title = metadata?.title ?? radio.name;
  return (
    <div className="playing-info">
      {source && source !== failed ? (
        <img
          src={source}
          srcSet={logoSrcSet}
          sizes={logoSrcSet ? "52px" : undefined}
          width="52"
          height="52"
          alt=""
          referrerPolicy="no-referrer"
          onError={() => setFailed(source)}
        />
      ) : (
        <span className="on-air-icon">
          <RadioTower size={22} aria-hidden="true" />
        </span>
      )}
      <div>
        {link ? (
          <Link to={radioPath(radio.slug)}>{title}</Link>
        ) : (
          <strong>{title}</strong>
        )}
        {metadata?.artist && <small>{metadata.artist}</small>}
      </div>
    </div>
  );
}

function SessionProgress({ clock, playing }: { clock: PlaybackClock; playing: boolean }) {
  const [sample, setSample] = useState(() => performance.now());
  const elapsedSeconds = (clock.elapsed +
    (clock.startedAt === null ? 0 : Math.max(0, sample - clock.startedAt))) / 1000;
  useEffect(() => {
    if (clock.startedAt === null) return;
    const timer = window.setInterval(() => setSample(performance.now()), 200);
    return () => window.clearInterval(timer);
  }, [clock]);
  const seconds = Math.floor(elapsedSeconds);
  const progress = 0.99 * -Math.expm1(-elapsedSeconds / 180);
  const parts = [Math.floor(seconds / 60) % 60, seconds % 60];
  if (seconds >= 3600) parts.unshift(Math.floor(seconds / 3600));
  return (
    <>
      <span className="session-time" aria-label="Tempo de reprodução">
        {parts.map((part) => String(part).padStart(2, "0")).join(":")}
      </span>
      <span className="shrink-0 text-sm font-semibold">{playing ? "Ao vivo" : "—"}</span>
      <span className="session-activity" aria-hidden="true">
        <span style={{ transform: `scaleX(${progress})` }} />
      </span>
    </>
  );
}

export function PlayerBar() {
  const { radio, status, metadata, stop, volume, changeVolume, mainVisible } =
    useContext(Player)!;
  if (
    !radio ||
    mainVisible ||
    (status !== "playing" && status !== "loading" && status !== "blocked")
  )
    return null;
  const message = playbackMessage[status];
  return (
    <aside className="player-bar" aria-label="Player">
      <div className="player-info">
        <NowPlayingInfo radio={radio} metadata={metadata} link />
        {(status === "loading" || status === "blocked") && (
          <small role="status">{message}</small>
        )}
      </div>
      <div className="player-controls">
        <FavoriteButton slug={radio.slug} compact />
        <PlayButton radio={radio} compact />
      </div>
      <VolumeControl volume={volume} changeVolume={changeVolume} />
      {status === "playing" && <span className="player-live">Ao vivo</span>}
      <button
        type="button"
        className="icon-button"
        aria-label="Fechar player"
        onClick={stop}
      >
        <X size={22} />
      </button>
    </aside>
  );
}
