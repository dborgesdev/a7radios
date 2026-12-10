import { vimeoOrigin } from './tutorials'

type VimeoPlayer = {
  ready(): Promise<void>
  on(event: 'playing' | 'error', callback: () => void): void
  on(event: 'timeupdate', callback: (progress: { percent: number }) => void): void
  getDuration(): Promise<number>
  setCurrentTime(seconds: number): Promise<number>
  destroy(): Promise<void>
}
type VimeoWindow = Window & { Vimeo?: { Player: new (iframe: HTMLIFrameElement) => VimeoPlayer } }
let sdk: Promise<NonNullable<VimeoWindow['Vimeo']>> | undefined

export function loadVimeo() {
  sdk ??= new Promise<NonNullable<VimeoWindow['Vimeo']>>((resolve, reject) => {
    const script = document.createElement('script')
    const fail = () => {
      window.clearTimeout(timeout)
      script.remove()
      reject(new Error('Não foi possível carregar o player do Vimeo.'))
    }
    const timeout = window.setTimeout(fail, 12000)
    script.src = vimeoOrigin + '/api/player.js'
    script.async = true
    script.referrerPolicy = 'strict-origin-when-cross-origin'
    script.onload = () => {
      const vimeo = (window as VimeoWindow).Vimeo
      if (!vimeo?.Player) return fail()
      window.clearTimeout(timeout)
      resolve(vimeo)
    }
    script.onerror = fail
    document.head.append(script)
  }).catch(error => {
    sdk = undefined
    throw error
  })
  return sdk
}
