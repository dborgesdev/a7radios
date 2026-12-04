import { useEffect, useRef, useState } from 'react'

export function OwnerRadioImage({ path, nonce }: { path: string; nonce: string }) {
  const [source, setSource] = useState('')
  const [visible, setVisible] = useState(false)
  const placeholder = useRef<HTMLSpanElement>(null)
  useEffect(() => {
    if (!placeholder.current || visible) return
    const observer = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) setVisible(true)
    }, { rootMargin: '200px' })
    observer.observe(placeholder.current)
    return () => observer.disconnect()
  }, [visible])
  useEffect(() => {
    if (!visible) return
    const controller = new AbortController()
    let local = ''
    fetch(path, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal, headers: { 'X-WP-Nonce': nonce } })
      .then(response => response.ok && response.headers.get('Content-Type')?.startsWith('image/') ? response.blob() : null)
      .then(blob => {
        if (!blob || controller.signal.aborted) return
        local = URL.createObjectURL(blob)
        setSource(local)
      }).catch(() => undefined)
    return () => { controller.abort(); if (local) URL.revokeObjectURL(local) }
  }, [path, nonce, visible])
  return source ? <img src={source} width="72" height="72" alt="" /> : <span ref={placeholder} className="owner-image-placeholder" aria-hidden="true" />
}
