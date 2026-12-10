import { useEffect, useId, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { ApiError, api } from '../api'
import { useAuth } from '../auth'

export const contactEmail = 'a7radios@gmail.com'
const subjects = {
  general: 'Dúvidas gerais',
  registration: 'Cadastro de rádio',
  edit: 'Alteração de rádio cadastrada',
  playback: 'Problemas na reprodução',
  suggestion: 'Sugestões',
  other: 'Outros assuntos',
}
const failure = 'Não foi possível enviar sua mensagem. Tente novamente ou entre em contato pelo e-mail ' + contactEmail + '.'

type RadioOption = { id: number; name: string }
export type ContactContext =
  | { origin: 'public' | 'registration' }
  | { origin: 'edit'; radio: RadioOption }
  | { origin: 'support'; radios: RadioOption[] }

export function ContactForm({ context, headingId, afterHeading }: {
  context: ContactContext; headingId?: string; afterHeading?: ReactNode
}) {
  const { value } = useAuth()
  const owner = context.origin !== 'public'
  const user = owner ? value?.user : undefined
  const id = useId()
  const [busy, setBusy] = useState(false)
  const sending = useRef(false)
  const confirmation = useRef<HTMLDivElement>(null)
  const [sent, setSent] = useState(false)
  const [error, setError] = useState('')
  const [fieldError, setFieldError] = useState<{ name: string; message: string }>()
  useEffect(() => {
    if (sent) confirmation.current?.focus()
  }, [sent])

  function fieldMessage(name: string) {
    return fieldError?.name === name && <small id={id + name} className="error" role="alert">{fieldError.message}</small>
  }
  function fieldProps(name: string) {
    return { name, 'aria-invalid': fieldError?.name === name || undefined,
      'aria-describedby': fieldError?.name === name ? id + name : undefined }
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (sending.current) return
    const form = event.currentTarget
    const invalid = Array.from(form.elements).find(
      (field): field is HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement =>
        (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement) &&
        (!field.validity.valid || (field.required && !field.value.trim())),
    )
    setError('')
    setFieldError(undefined)
    if (invalid) {
      setFieldError({ name: invalid.name, message: invalid.validity.typeMismatch
        ? 'Informe um endereço de e-mail válido.' : 'Preencha este campo.' })
      invalid.focus()
      return
    }
    const data = new FormData(form)
    const radioId = context.origin === 'edit' ? context.radio.id : Number(data.get('radioId')) || undefined
    sending.current = true
    setBusy(true)
    let failedField: string | undefined
    try {
      const result = await api<{ sent: true }>('/contact', {
        method: 'POST', cache: 'no-store', redirect: 'error',
        headers: { 'Content-Type': 'application/json', ...(owner && value?.nonce ? { 'X-WP-Nonce': value.nonce } : {}) },
        body: JSON.stringify({ name: String(data.get('name')).trim(), email: String(data.get('email')).trim(),
          subject: data.get('subject'), message: String(data.get('message')).trim(), origin: context.origin,
          website: data.get('website'), radioId }),
      })
      if (!result?.sent) throw new Error(failure)
      setSent(true)
    } catch (cause) {
      if (cause instanceof ApiError) {
        failedField = cause.field
        if (failedField) setFieldError({ name: failedField, message: cause.message })
        if (cause.status === 429) setError('Limite de envio atingido. Aguarde ou use o e-mail abaixo.')
      }
      setError(current => current || failure)
    } finally {
      sending.current = false
      setBusy(false)
      if (failedField) {
        const field = form.elements.namedItem(failedField)
        if (field instanceof HTMLElement) requestAnimationFrame(() => field.focus())
      }
    }
  }

  return <>
    <h2 id={headingId} tabIndex={-1}>Fale conosco</h2>
    {afterHeading}
    <p className="muted">Envie sua mensagem para a equipe do A7 Rádios.</p>
    <div aria-live="polite">{busy && <span className="sr-only">Enviando mensagem…</span>}</div>
    {sent && <div ref={confirmation} tabIndex={-1} className="mt-4">
      <strong>Mensagem enviada!</strong>
      <p>Sua mensagem foi encaminhada à nossa equipe.</p>
    </div>}
    {!sent && <form className="form mt-4" noValidate onSubmit={submit}
      onChange={() => setFieldError(undefined)} aria-busy={busy}>
      <fieldset disabled={busy} className="grid gap-4">
        <label>Nome<input {...fieldProps('name')} required maxLength={120} autoComplete="name"
          placeholder="Seu nome completo" defaultValue={user?.name} readOnly={owner} />{fieldMessage('name')}</label>
        <label>E-mail<input {...fieldProps('email')} required type="email" maxLength={254} autoComplete="email"
          placeholder="Seu endereço de e-mail" defaultValue={user?.email} readOnly={owner} />{fieldMessage('email')}</label>
        <label>Assunto<select {...fieldProps('subject')} required defaultValue={
          context.origin === 'registration' || context.origin === 'edit' ? context.origin : ''
        }>
          <option value="" disabled>Selecione o assunto</option>
          {Object.entries(subjects).map(([key, title]) => <option key={key} value={key}>{title}</option>)}
        </select>{fieldMessage('subject')}</label>
        {context.origin === 'edit' && <p>Rádio relacionada: {context.radio.name}{fieldMessage('radioId')}</p>}
        {context.origin === 'support' && context.radios.length > 0 && <label>Rádio relacionada (opcional)
          <select {...fieldProps('radioId')} defaultValue="">
            <option value="">Nenhuma rádio selecionada</option>
            {context.radios.map(radio => <option key={radio.id} value={radio.id}>{radio.name}</option>)}
          </select>{fieldMessage('radioId')}</label>}
        <label>Mensagem<textarea {...fieldProps('message')} required rows={5} maxLength={4000}
          placeholder="Como podemos ajudar?" />{fieldMessage('message')}</label>
        <label hidden>Deixe este campo em branco<input name="website" autoComplete="off" tabIndex={-1} /></label>
      </fieldset>
      {error && <p role="alert" className="error">{error}</p>}
      <p className="muted text-sm">Os dados deste formulário são encaminhados por e-mail para responder à sua solicitação. <a className="underline"
        href="/privacidade/" target="_blank" rel="noopener noreferrer">Política de Privacidade</a></p>
      <button type="submit" className="button primary" disabled={busy}>{busy ? 'Enviando…' : 'Enviar mensagem'}</button>
    </form>}
    <p className="mt-4">Se preferir, envie um e-mail diretamente para <strong><a href={'mailto:' + contactEmail}>{contactEmail}</a></strong>.</p>
  </>
}
