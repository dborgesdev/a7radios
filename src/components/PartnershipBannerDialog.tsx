import { Download, Image, X } from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import banner from '../../wordpress/plugins/a7-radios/partnership-banner.json'

const publicUrl = new URL(banner.file, banner.portal).href
const alt = 'A7 Rádios — Rádios do Brasil em um só lugar'
const embed = `<a href="${banner.portal}" target="_blank" rel="noopener noreferrer">\n  <img src="${publicUrl}" alt="${alt}" width="777" height="197" style="max-width:100%;height:auto">\n</a>`

export function PartnershipBannerLink() {
  const [open, setOpen] = useState(false)
  return <>
    <button type="button" className="tutorial-link" aria-haspopup="dialog" onClick={() => setOpen(true)}>
      <Image size={15} aria-hidden="true" />Baixe nosso banner e adicione ao site da sua rádio!
    </button>
    {open && <PartnershipBannerDialog onClose={() => setOpen(false)} />}
  </>
}

export function PartnershipBannerDialog({ onClose }: { onClose: () => void }) {
  const dialog = useRef<HTMLDialogElement>(null)
  const heading = useRef<HTMLHeadingElement>(null)
  const titleId = useId()

  useEffect(() => {
    const element = dialog.current
    const trigger = document.activeElement
    const overflow = document.documentElement.style.overflow
    element?.showModal()
    heading.current?.focus({ preventScroll: true })
    document.documentElement.style.overflow = 'hidden'
    return () => {
      element?.close()
      document.documentElement.style.overflow = overflow
      if (trigger instanceof HTMLElement && trigger.isConnected) trigger.focus({ preventScroll: true })
    }
  }, [])

  return <dialog ref={dialog} className="document-dialog partnership-dialog text-left" aria-labelledby={titleId}
    onCancel={event => { event.preventDefault(); onClose() }}>
    <header className="tutorial-heading flex items-start justify-between gap-2">
      <h2 ref={heading} id={titleId} tabIndex={-1}>{banner.title}</h2>
      <button type="button" className="icon-button shrink-0" aria-label="Fechar instruções" onClick={onClose}><X size={20} /></button>
    </header>
    <div className="partnership-body">
      <div className="partnership-presentation">
        <p>{banner.intro}</p>
        <img className="rounded-lg" src={'/' + banner.file} alt={alt} width={777} height={197} />
        <a className="button secondary" href={'/' + banner.file} download={banner.file}><Download size={18} aria-hidden="true" /> Baixar banner</a>
      </div>
      <section>
        <h3>Como adicionar o banner</h3>
        <ol className="list-decimal pl-5">
          <li>Baixe a imagem do banner.</li>
          <li>Adicione-a à seção de parceiros ou ao rodapé do seu site.</li>
          <li>Vincule a imagem ao endereço abaixo.</li>
        </ol>
        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
          <a href={banner.portal} target="_blank" rel="noopener noreferrer">{banner.portal}</a>
          <CopyButton value={banner.portal} label="Copiar endereço" />
        </div>
      </section>
      <details>
        <summary>Prefere utilizar o código HTML?</summary>
        <p>Copie o código abaixo e insira diretamente no HTML do seu site.</p>
        <pre><code>{embed}</code></pre>
        <CopyButton value={embed} label="Copiar HTML" />
      </details>
      <p className="muted">{banner.note}</p>
    </div>
    <footer><button className="button primary" type="button" onClick={onClose}>Entendi</button></footer>
  </dialog>
}

function CopyButton({ value, label }: { value: string; label: string }) {
  const [result, setResult] = useState<'idle' | 'copied' | 'failed'>('idle')
  const timeout = useRef<number>(undefined)
  useEffect(() => () => window.clearTimeout(timeout.current), [])

  async function copy() {
    window.clearTimeout(timeout.current)
    try {
      await navigator.clipboard.writeText(value)
      setResult('copied')
    } catch {
      setResult('failed')
    }
    timeout.current = window.setTimeout(() => setResult('idle'), 3000)
  }

  return <span className="partnership-copy">
    <button className="button secondary" type="button" onClick={() => void copy()}>
      <span aria-hidden="true">{label}</span>
      <span aria-hidden="true">Falha ao copiar</span>
      <span>{result === 'copied' ? 'Copiado!' : result === 'failed' ? 'Falha ao copiar' : label}</span>
    </button>
    <span className="sr-only" role="status">
      {result === 'copied' ? `${label}: copiado com sucesso.` :
        result === 'failed' ? 'Não foi possível copiar. Selecione o texto e copie manualmente.' : ''}
    </span>
  </span>
}
