import { version } from '../../package.json'
import type { Radio } from '../domain'

export const parameter = 'diagnostico'
const storageKey = 'a7:playback-diagnostic:1'
const limit = 600
const checkpointMs = 2_000
const mediaEvents = [
  'loadstart', 'loadedmetadata', 'loadeddata', 'canplay', 'canplaythrough',
  'play', 'playing', 'waiting', 'stalled', 'suspend', 'pause', 'ended',
  'error', 'abort', 'emptied', 'seeking', 'seeked', 'durationchange', 'ratechange',
]

type Reason = 'manual' | 'route-autoplay' | 'station-change' | 'user-pause' |
  'external-pause' | 'user-stop' | 'manual-reconnect' | 'source-recovery' | 'provider-cleanup'
type Operation = 'play' | 'pause' | 'load' | 'set-source' | 'clear-source'
type Entry = { at: string; elapsedMs: number; event: string; details?: object }
type Summary = {
  interruptions: number; interruptionMs: number; bufferingMs: number; reconnects: number; recoveries: number;
  manualMarks: number; evictedEvents: number; playbackStarts: number;
  lastStartLatencyMs?: number; storageUnavailable: boolean;
}
type Report = { startedAt: number; summary: Summary; events: Entry[] }
type Connection = EventTarget & {
  effectiveType?: string; type?: string; rtt?: number; downlink?: number; saveData?: boolean;
}
type Terminal = 'unexpected-pause' | 'media-error' | 'ended' | 'unexpected-reset'
type Interruption = { at: number; kind: 'buffering' | Terminal; terminal?: Terminal; bufferingEndedAt?: number }
const listeners = new Set<() => void>()
let current: Recorder | undefined
let snapshot: (Summary & { monitoringMs: number }) | undefined
let target: { element: HTMLAudioElement; station: () => Radio | undefined } | undefined

export function subscribe(listener: () => void) {
  listeners.add(listener)
  return () => { listeners.delete(listener) }
}
export function getSnapshot() { return snapshot }

function readReport(): Report | undefined {
  const value = sessionStorage.getItem(storageKey)
  if (!value || value.length > 2_000_000) return
  const report = JSON.parse(value) as Report | null
  if (report && Number.isFinite(report.startedAt) &&
      report.summary && Array.isArray(report.events) && report.events.length <= limit) return report
}

export function attachAudio(element: HTMLAudioElement, station: () => Radio | undefined) {
  target = { element, station }
  syncDiagnostic(location.search, true)
  return () => {
    if (target?.element !== element) return
    current?.dispose()
    current = undefined
    target = undefined
    snapshot = undefined
  }
}

export function syncDiagnostic(search: string, restore = false) {
  if (current || !target) return
  let previous: Report | undefined
  let storageUnavailable = false
  if (restore) {
    try { previous = readReport() } catch { storageUnavailable = true }
  }
  if (!previous && !new URLSearchParams(search).getAll(parameter).includes('1')) return
  current = new Recorder(target.element, target.station, previous, storageUnavailable)
  current.publish()
}

export function endDiagnostic() {
  current?.dispose()
  current = undefined
  try { sessionStorage.removeItem(storageKey) } catch { /* Storage may be blocked. */ }
  snapshot = undefined
  listeners.forEach(listener => listener())
}

export function markDiagnostic() { current?.mark() }
export function exportDiagnostic() { current?.download() }

export function recordOperation(operation: Operation, reason: Reason, origin: string, next?: Radio, attempt?: number) {
  current?.operation(operation, reason, origin, next, attempt)
}

export function recordPlayRejection(error: unknown, attempt: number, superseded: boolean) {
  current?.rejection(error, attempt, superseded)
}

export function observePlayerCode<T>(origin: string, code: () => T): T {
  try {
    return code()
  } catch (error) {
    current?.add('player-javascript-error', { origin, name: errorName(error) })
    throw error
  }
}

function errorName(error: unknown) {
  const names = ['AbortError', 'NotAllowedError', 'NotSupportedError', 'SecurityError',
    'InvalidStateError', 'TypeError', 'RangeError', 'ReferenceError', 'Error']
  return error instanceof Error && names.includes(error.name) ? error.name : 'Unknown'
}

function stationInfo(radio?: Radio) {
  if (!radio) return undefined
  let streamOrigin: string | undefined
  try {
    const url = new URL(radio.streamUrl, location.origin)
    if (url.protocol === 'https:' || url.protocol === 'http:') streamOrigin = url.origin.slice(0, 320)
  } catch { /* An invalid URL has no reportable origin. */ }
  return { id: radio.id, slug: radio.slug.slice(0, 160), name: radio.name.slice(0, 160), streamOrigin }
}

function mediaErrorInfo(error: MediaError | null) {
  if (!error) return undefined
  // Browser messages can embed the full source URL or other request data.
  const safeCode = /^(?:PIPELINE_ERROR_[A-Z_]+|DEMUXER_ERROR_[A-Z_]+|DECODER_ERROR_[A-Z_]+|MEDIA_ERR_[A-Z_]+)\b/
  const safeMessage = /^(?:MEDIA_ELEMENT_ERROR: )?(?:Empty src attribute|Format error|Network error|Decode error)(?:\.)?$/i
  const message = error.message.match(safeMessage)?.[0] ?? error.message.match(safeCode)?.[0]
  const description = [
    '', 'Reprodução abortada.', 'Falha de rede durante a mídia.',
    'Falha na decodificação.', 'Origem ou formato de mídia não suportado.',
  ][error.code]
  return {
    code: error.code,
    message: message ?? description,
    nativeMessageOmitted: Boolean(error.message && message !== error.message),
  }
}

class Recorder {
  private readonly report: Report
  private readonly controller = new AbortController()
  private readonly connection = (navigator as Navigator & { connection?: Connection }).connection
  private readonly timer: number
  private tick = performance.now()
  private wallTick = Date.now()
  private dirty = false
  private hasPlayed: boolean
  private intended: boolean
  private request?: { at: number; attempt?: number }
  private interruption?: Interruption
  private station: ReturnType<typeof stationInfo>
  private documentOffset: number
  private readonly documentStarted = performance.now()

  constructor(private readonly audio: HTMLAudioElement, station: () => Radio | undefined, previous?: Report, storageUnavailable = false) {
    this.report = previous ?? {
      startedAt: Date.now(), events: [],
      summary: {
        interruptions: 0, interruptionMs: 0, bufferingMs: 0, reconnects: 0, recoveries: 0,
        manualMarks: 0, evictedEvents: 0, playbackStarts: 0, storageUnavailable,
      },
    }
    this.documentOffset = Math.max(0, Date.now() - this.report.startedAt, this.report.events.at(-1)?.elapsedMs ?? 0)
    this.station = stationInfo(station())
    this.intended = !audio.paused && !audio.ended && !audio.error
    this.hasPlayed = this.intended && audio.currentTime > 0
    const options = { signal: this.controller.signal }
    for (const event of mediaEvents) audio.addEventListener(event, this.onMedia, options)
    for (const event of ['visibilitychange', 'freeze', 'resume']) document.addEventListener(event, this.onEnvironment, options)
    for (const event of ['online', 'offline', 'pagehide', 'pageshow']) window.addEventListener(event, this.onEnvironment, options)
    this.connection?.addEventListener('change', this.onEnvironment, options)
    const navigation = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined
    this.add(previous ? 'document-restored' : 'diagnostic-start', {
      version, development: import.meta.env.DEV, navigation: navigation?.type,
      userAgent: navigator.userAgent.slice(0, 512), platform: navigator.platform.slice(0, 100),
      viewport: { width: innerWidth, height: innerHeight },
      visibility: document.visibilityState, ...this.network(), station: this.station, media: this.media(),
    })
    this.checkpoint()
    this.timer = window.setInterval(this.heartbeat, checkpointMs)
  }

  private elapsed() {
    return Math.round(this.documentOffset + performance.now() - this.documentStarted)
  }

  private network() {
    const c = this.connection
    return {
      online: navigator.onLine,
      connection: c && { type: c.type, effectiveType: c.effectiveType, rttMs: c.rtt, downlinkMbps: c.downlink, saveData: c.saveData },
    }
  }

  private media() {
    const audio = this.audio
    const ranges = audio.buffered
    const buffered: [number, number][] = []
    for (let i = Math.max(0, ranges.length - 4); i < ranges.length; i++) buffered.push([ranges.start(i), ranges.end(i)])
    return {
      readyState: audio.readyState, networkState: audio.networkState, paused: audio.paused,
      ended: audio.ended, seeking: audio.seeking, currentTime: audio.currentTime,
      duration: Number.isFinite(audio.duration) ? audio.duration : audio.duration === Infinity ? 'infinite' : undefined,
      buffered, bufferedRangeCount: ranges.length, error: mediaErrorInfo(audio.error),
    }
  }

  add(event: string, details?: object) {
    const events = this.report.events
    if (events.length === limit) {
      events.shift()
      this.report.summary.evictedEvents++
    }
    events.push({ at: new Date().toISOString(), elapsedMs: this.elapsed(), event, details })
    this.dirty = true
  }

  private checkpoint() {
    if (!this.dirty) return
    try {
      sessionStorage.setItem(storageKey, JSON.stringify(this.report))
      this.dirty = false
    } catch {
      this.report.summary.storageUnavailable = true
    }
  }

  publish() {
    const open = this.interruption
    const now = performance.now()
    snapshot = {
      ...this.report.summary,
      monitoringMs: this.elapsed(),
      interruptionMs: this.report.summary.interruptionMs + (open ? Math.round(now - open.at) : 0),
      bufferingMs: this.report.summary.bufferingMs +
        (open?.kind === 'buffering' ? Math.round((open.bufferingEndedAt ?? now) - open.at) : 0),
    }
    listeners.forEach(listener => listener())
  }

  private heartbeat = () => {
    const now = performance.now()
    const wall = Date.now()
    const monotonicMs = Math.round(now - this.tick)
    const wallMs = wall - this.wallTick
    this.tick = now
    this.wallTick = wall
    if (monotonicMs > checkpointMs * 2 || wallMs > checkpointMs * 2) {
      this.add('timer-gap', { expectedMs: checkpointMs, monotonicMs, wallMs, visibility: document.visibilityState, media: this.media() })
    }
    this.checkpoint()
    this.publish()
  }

  private onEnvironment = (event: Event) => {
    const persisted = event instanceof PageTransitionEvent ? event.persisted : undefined
    this.add(event.type === 'change' ? 'connection-change' : event.type, {
      persisted, visibility: document.visibilityState, ...this.network(), media: this.media(),
    })
    if (event.type === 'pagehide' && !persisted) this.finishInterruption('document-unloaded')
    this.checkpoint()
  }

  private startInterruption(kind: Interruption['kind']) {
    if (this.interruption) return
    this.interruption = { kind, at: performance.now() }
    this.report.summary.interruptions++
    this.add('interruption-start', { kind, station: this.station })
  }

  private finishInterruption(outcome: string) {
    const interruption = this.interruption
    if (!interruption) return
    const now = performance.now()
    const durationMs = Math.round(now - interruption.at)
    const bufferingMs = interruption.kind === 'buffering'
      ? Math.round((interruption.bufferingEndedAt ?? now) - interruption.at) : 0
    this.report.summary.interruptionMs += durationMs
    this.report.summary.bufferingMs += bufferingMs
    if (outcome === 'playing') this.report.summary.recoveries++
    this.add('interruption-end', { kind: interruption.kind, terminal: interruption.terminal, durationMs, bufferingMs, outcome, station: this.station })
    this.interruption = undefined
  }

  private onMedia = (event: Event) => {
    const audio = this.audio
    this.add('media:' + event.type, { station: this.station, media: this.media() })
    if (event.type === 'playing' && !audio.paused && audio.readyState >= HTMLMediaElement.HAVE_FUTURE_DATA) {
      this.intended = true
      this.hasPlayed = true
      this.finishInterruption('playing')
      if (this.request) {
        const latencyMs = Math.round(performance.now() - this.request.at)
        this.report.summary.playbackStarts++
        this.report.summary.lastStartLatencyMs = latencyMs
        this.add('playback-started', { latencyMs, attempt: this.request.attempt, station: this.station })
        this.request = undefined
      }
    }
    if (!this.intended) return
    if (event.type === 'waiting' && this.hasPlayed && !audio.paused && !audio.seeking &&
        audio.readyState < HTMLMediaElement.HAVE_FUTURE_DATA) this.startInterruption('buffering')
    if (event.type === 'error' && audio.error) this.terminal('media-error')
    if (event.type === 'ended' && audio.ended) this.terminal('ended')
    if (event.type === 'pause' && audio.paused && !audio.ended && !audio.error) this.terminal('unexpected-pause')
    if (event.type === 'emptied' && this.hasPlayed && audio.readyState === HTMLMediaElement.HAVE_NOTHING) this.terminal('unexpected-reset')
  }

  private terminal(kind: Terminal) {
    if (this.hasPlayed) {
      this.startInterruption(kind)
      if (this.interruption?.kind === 'buffering') {
        this.interruption.terminal = kind
        this.interruption.bufferingEndedAt = performance.now()
      }
    }
    this.add('playback-terminal', { kind, afterPlaying: this.hasPlayed, attempt: this.request?.attempt })
    this.intended = false
    this.hasPlayed = false
    this.request = undefined
  }

  operation(operation: Operation, reason: Reason, origin: string, next?: Radio, attempt?: number) {
    if (operation === 'pause') {
      this.finishInterruption(reason)
      this.intended = false
      this.hasPlayed = false
      this.request = undefined
    }
    if (operation === 'set-source') this.station = stationInfo(next)
    if (operation === 'play') {
      this.finishInterruption(reason)
      if (reason === 'manual-reconnect' || reason === 'source-recovery') this.report.summary.reconnects++
      this.request = { at: performance.now(), attempt }
      this.intended = true
    }
    this.add('operation:' + operation, { reason, origin, attempt, station: this.station, media: this.media() })
    if (operation === 'clear-source') this.station = undefined
  }

  rejection(error: unknown, attempt: number, superseded: boolean) {
    this.add('play-rejected', { name: errorName(error), attempt, superseded, media: this.media() })
    if (this.request?.attempt === attempt) {
      this.request = undefined
      this.intended = false
    }
  }

  mark() {
    this.report.summary.manualMarks++
    this.add('user-reported-stall', { station: this.station, visibility: document.visibilityState, ...this.network(), media: this.media() })
    this.checkpoint()
    this.publish()
  }

  download() {
    this.add('report-exported')
    this.checkpoint()
    this.publish()
    const url = URL.createObjectURL(new Blob([JSON.stringify({
      schema: 1,
      portalVersion: version,
      startedAt: new Date(this.report.startedAt).toISOString(),
      exportedAt: new Date().toISOString(),
      summary: snapshot,
      limits: {
        maxEvents: limit,
        playback: 'Interrupções inferidas por eventos e estado. Waiting com falta de dados após playing indica buffering suspeito, sem confirmação de falha audível.',
        duration: 'A duração estimada vai do primeiro sinal até a retomada, uma nova ação do player ou o fim da observação. Após uma falha terminal, o tempo de buffering deixa de crescer.',
        storage: 'O relatório fica na aba. Eventos recentes podem se perder se a página terminar antes da próxima gravação (ciclo de 2 s). Eventos antigos são removidos quando o limite é atingido.',
        privacy: 'Do streaming, somente protocolo, servidor e porta. Mensagens nativas livres são omitidas.',
      },
      openInterruption: this.interruption && { kind: this.interruption.kind, terminal: this.interruption.terminal },
      events: this.report.events,
    }, null, 2)], { type: 'application/json' }))
    try {
      const link = document.createElement('a')
      link.href = url
      link.download = 'a7-diagnostico-' + new Date().toISOString().replace(/[:.]/g, '-') + '.json'
      document.body.append(link)
      try { link.click() } finally { link.remove() }
    } finally {
      window.setTimeout(() => URL.revokeObjectURL(url), 30_000)
    }
  }

  dispose() {
    this.finishInterruption('monitoring-ended')
    this.checkpoint()
    this.controller.abort()
    window.clearInterval(this.timer)
  }
}
