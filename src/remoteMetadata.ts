import { demo } from './api'
import type { Radio } from './domain'
import type { NowPlaying } from './metadata'

const pollInterval = 30_000

function metadataSource(radio: Radio) {
  try {
    const stream = new URL(radio.streamUrl)
    if (stream.protocol !== 'https:' || stream.username || stream.password || stream.hash) return
    const mount = /^\/([a-zA-Z0-9]{1,64})$/.exec(stream.pathname)?.[1]
    if (stream.origin === 'https://stream.zeno.fm' && mount && !stream.search) {
      return { events: 'https://api.zeno.fm/mounts/metadata/subscribe/' + mount }
    }
    if (radio.metadataOrigin) return { shoutcast: radio.metadataOrigin }
  } catch { /* Streams without a recognized metadata source use the native fallback. */ }
}

function normalizeTitle(value: unknown): NowPlaying | undefined {
  if (typeof value !== 'string') return
  const title = value.trim().slice(0, 180)
  if (!title) return
  const parts = title.split(' - ').map(part => part.trim())
  return parts.length === 2 && parts[0] && parts[1] ? { artist: parts[0], title: parts[1] } : { title }
}

export function listenToRemoteMetadata(
  radio: Radio,
  nextPoll: Map<string, number>,
  update: (value?: NowPlaying) => void,
) {
  const source = demo ? undefined : metadataSource(radio)
  if (!source) return () => undefined
  const { events: eventsUrl, shoutcast: origin } = source

  let disconnect: (() => void) | undefined
  function suspend() {
    disconnect?.()
    disconnect = undefined
  }
  function syncVisibility() {
    suspend()
    if (document.hidden) return

    if (eventsUrl && typeof EventSource !== 'undefined') {
      const events = new EventSource(eventsUrl)
      let closed = false
      events.onmessage = event => {
        if (closed || typeof event.data !== 'string' || event.data.length > 8192) return
        try {
          const payload = JSON.parse(event.data)
          if (payload && Object.hasOwn(payload, 'streamTitle')) update(normalizeTitle(payload.streamTitle))
        } catch { /* Heartbeats and malformed messages carry no track data. */ }
      }
      events.onerror = () => { if (!closed) update(undefined) }
      // Named ping events need no action. EventSource manages reconnects and Last-Event-ID.
      disconnect = () => { closed = true; events.close() }
    } else if (origin) {
      let active = true
      let request: AbortController | undefined
      let timer: number
      let interval = pollInterval
      const key = radio.id + ':' + radio.streamUrl
      function schedule() {
        const delay = Math.max(0, (nextPoll.get(key) ?? 0) - performance.now())
        timer = window.setTimeout(poll, delay)
      }
      async function poll() {
        if (!active || document.hidden) return
        nextPoll.set(key, performance.now() + interval)
        const controller = new AbortController()
        request = controller
        const timeout = window.setTimeout(() => controller.abort(), 5000)
        let next: NowPlaying | undefined
        let retryAfter = 0
        try {
          const response = await fetch('/app/wp-json/a7-radios/v1/radios/' + radio.id + '/metadata', { signal: controller.signal })
          const matchesSource = response.headers.get('X-A7-Metadata-Source') === origin
          if (response.ok && response.status !== 204 && matchesSource) {
            next = normalizeTitle((await response.json())?.title)
          }
          if (response.status === 204 && matchesSource) {
            retryAfter = Math.min(900, Math.max(0, Number(response.headers.get('Retry-After')) || 0)) * 1000
          }
          if (response.status === 404 || (response.status === 204 && !matchesSource)) {
            if (active) update(undefined)
            return
          }
        } catch { /* Playback continues using the station identity or native cues. */ }
        finally { window.clearTimeout(timeout); request = undefined }
        if (!active) return
        interval = next ? pollInterval : Math.min(interval * 2, 120_000)
        nextPoll.set(key, performance.now() + Math.max(interval, retryAfter))
        update(next)
        schedule()
      }
      schedule()
      disconnect = () => { active = false; request?.abort(); window.clearTimeout(timer) }
    }
  }
  document.addEventListener('visibilitychange', syncVisibility)
  window.addEventListener('pagehide', suspend)
  window.addEventListener('pageshow', syncVisibility)
  syncVisibility()
  return () => {
    document.removeEventListener('visibilitychange', syncVisibility)
    window.removeEventListener('pagehide', suspend)
    window.removeEventListener('pageshow', syncVisibility)
    suspend()
  }
}
