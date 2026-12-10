import { Play, X } from 'lucide-react'
import { useEffect, useEffectEvent, useId, useRef, useState, type CSSProperties, type RefObject } from 'react'
import { usePauseRadio } from '../player'
import { tutorials, videoUrl, type TutorialId } from '../tutorials'
import { loadVimeo } from '../vimeo'

const desktopLayout = '(width >= 64rem)'
const videoAspectRatios = { desktop: 16 / 9, mobile: 6 / 13 }
const videoLoadTimeout = 15000

export function TutorialLink({ tutorial, label, onOpen }: {
  tutorial: TutorialId
  label?: string
  onOpen?: (tutorial: TutorialId, trigger: HTMLButtonElement) => void
}) {
  const [open, setOpen] = useState(false)
  const dialog = useRef<HTMLDialogElement>(null)
  const trigger = useRef<HTMLButtonElement>(null)
  const restoreFocus = useRef(false)
  const headingId = useId()

  useEffect(() => {
    if (open) {
      dialog.current?.showModal()
      dialog.current?.querySelector('h2')?.focus({ preventScroll: true })
      restoreFocus.current = true
    } else if (restoreFocus.current) {
      trigger.current?.focus({ preventScroll: true })
      restoreFocus.current = false
    }
  }, [open])

  return <>
    <button ref={trigger} type="button" className="tutorial-link" aria-haspopup="dialog"
      onClick={event => onOpen ? onOpen(tutorial, event.currentTarget) : setOpen(true)}>
      <Play size={15} aria-hidden="true" />{label ?? tutorials[tutorial].label}
    </button>
    {open && <dialog className="document-dialog tutorial-dialog text-left" ref={dialog} aria-labelledby={headingId}
      onCancel={event => { event.preventDefault(); setOpen(false) }} onClose={() => setOpen(false)}>
      <TutorialContent tutorial={tutorial} headingId={headingId} onClose={() => setOpen(false)} />
    </dialog>}
  </>
}

export function TutorialContent({ tutorial, headingId, onClose }: {
  tutorial: TutorialId
  headingId: string
  onClose: () => void
}) {
  const heading = useRef<HTMLHeadingElement>(null)
  const definition = tutorials[tutorial]
  const [desktop, setDesktop] = useState(() => window.matchMedia(desktopLayout).matches)
  const [attempt, setAttempt] = useState(0)
  const progress = useRef(0)
  const layout = desktop ? 'desktop' : 'mobile'
  const variant = definition[layout]

  useEffect(() => {
    const media = window.matchMedia(desktopLayout)
    const update = () => setDesktop(media.matches)
    media.addEventListener('change', update)
    update()
    heading.current?.focus({ preventScroll: true })
    const overflow = document.documentElement.style.overflow
    document.documentElement.style.overflow = 'hidden'
    return () => {
      media.removeEventListener('change', update)
      document.documentElement.style.overflow = overflow
    }
  }, [])

  return <>
    <header className="tutorial-heading flex items-start justify-between gap-2">
      <h2 id={headingId} tabIndex={-1} ref={heading}>{definition.label}</h2>
      <button type="button" className="icon-button shrink-0" aria-label="Fechar tutorial" onClick={onClose}>
        <X size={20} />
      </button>
    </header>
    <TutorialVideo key={variant.id + '-' + attempt} title={definition.title} variant={variant}
      aspectRatio={videoAspectRatios[layout]} progress={progress} onRetry={() => setAttempt(current => current + 1)} />
  </>
}

function TutorialVideo({ title, variant, aspectRatio, progress, onRetry }: {
  title: string
  variant: (typeof tutorials)[TutorialId]['desktop' | 'mobile']
  aspectRatio: number
  progress: RefObject<number>
  onRetry: () => void
}) {
  const frame = useRef<HTMLIFrameElement>(null)
  const pauseRadio = usePauseRadio()
  const onPlaying = useEffectEvent(() => pauseRadio?.())
  const [state, setState] = useState<'loading' | 'ready' | 'failed'>('loading')
  const url = videoUrl(variant)

  useEffect(() => {
    const iframe = frame.current
    if (!iframe) return
    let active = true
    let player: InstanceType<Awaited<ReturnType<typeof loadVimeo>>['Player']> | undefined
    const fail = () => { if (active) setState('failed') }
    const timeout = window.setTimeout(fail, videoLoadTimeout)
    iframe.addEventListener('error', fail)
    const resumeAt = progress.current

    void loadVimeo().then(async vimeo => {
      if (!active) return
      player = new vimeo.Player(iframe)
      player.on('playing', () => { if (active) onPlaying() })
      player.on('error', fail)
      player.on('timeupdate', ({ percent }) => {
        if (active && Number.isFinite(percent)) progress.current = percent
      })
      await player.ready()
      if (!active) return
      window.clearTimeout(timeout)
      setState(current => current === 'failed' ? current : 'ready')
      // The recordings can have different durations. Restore the equivalent part without autoplay.
      if (resumeAt > 0 && resumeAt < 1) {
        const duration = await player.getDuration().catch(() => 0)
        if (active && duration > 0) await player.setCurrentTime(duration * resumeAt).catch(() => {})
      }
    }).catch(fail)

    return () => {
      active = false
      window.clearTimeout(timeout)
      iframe.removeEventListener('error', fail)
      void player?.destroy().catch(() => {})
    }
  }, [progress])

  return <>
    <div className="tutorial-video"
      style={{ '--video-ratio': aspectRatio } as CSSProperties}>
      {state !== 'failed' && <iframe ref={frame} src={url} title={title} allow="encrypted-media; fullscreen; picture-in-picture"
        allowFullScreen referrerPolicy="strict-origin-when-cross-origin" />}
      {state === 'failed' && <p role="alert">Não foi possível carregar o vídeo.</p>}
    </div>
    <div className="tutorial-help flex flex-wrap items-center gap-x-4">
      {state === 'loading' && <span role="status">Carregando vídeo…</span>}
      {state === 'failed' && <button type="button" className="tutorial-link" onClick={onRetry}>Tentar novamente</button>}
      <a className="tutorial-link" href={url} target="_blank" rel="noopener noreferrer">Abrir no Vimeo</a>
    </div>
  </>
}
