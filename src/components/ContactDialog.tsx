import { forwardRef, useId, useImperativeHandle, useRef, useState } from 'react'
import { X } from 'lucide-react'
import { ContactForm, type ContactContext } from './ContactForm'

export type ContactDialogHandle = { open: (trigger: HTMLElement) => void }

export const ContactDialog = forwardRef<ContactDialogHandle, { context: ContactContext }>(
  function ContactDialog({ context }, ref) {
    const headingId = useId()
    const dialog = useRef<HTMLDialogElement>(null)
    const trigger = useRef<HTMLElement>(null)
    const [version, setVersion] = useState(0)
    useImperativeHandle(ref, () => ({
      open(element) {
        trigger.current = element
        dialog.current?.showModal()
        dialog.current?.querySelector<HTMLElement>('h2')?.focus()
      },
    }))
    return <dialog ref={dialog} className="document-dialog text-left" aria-labelledby={headingId}
      onClose={() => { setVersion(current => current + 1); trigger.current?.focus() }}>
      <button type="button" aria-label="Fechar formulário de contato" className="icon-button float-right"
        onClick={() => dialog.current?.close()}><X size={20} /></button>
      <ContactForm key={version} context={context} headingId={headingId} />
    </dialog>
  },
)
