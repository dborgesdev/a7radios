import { forwardRef, useEffect, useId, useImperativeHandle, useRef, useState } from 'react'
import { X } from 'lucide-react'
import { useAuth } from '../auth'
import type { TutorialId } from '../tutorials'
import { ContactForm, type ContactContext } from './ContactForm'
import { TutorialContent, TutorialLink } from './TutorialDialog'

export type ContactDialogHandle = { open: (trigger: HTMLElement) => void }

export const ContactDialog = forwardRef<ContactDialogHandle, { context: ContactContext }>(
  function ContactDialog({ context }, ref) {
    const headingId = useId()
    const tutorialHeadingId = useId()
    const dialog = useRef<HTMLDialogElement>(null)
    const trigger = useRef<HTMLElement>(null)
    const tutorialTrigger = useRef<HTMLButtonElement>(null)
    const formScroll = useRef(0)
    const [tutorial, setTutorial] = useState<TutorialId>()
    const [version, setVersion] = useState(0)
    const { value } = useAuth()
    useEffect(() => {
      if (tutorial || !tutorialTrigger.current || !dialog.current?.open) return
      dialog.current.scrollTop = formScroll.current
      tutorialTrigger.current.focus({ preventScroll: true })
      tutorialTrigger.current = null
    }, [tutorial])
    function openTutorial(next: TutorialId, element: HTMLButtonElement) {
      tutorialTrigger.current = element
      formScroll.current = dialog.current?.scrollTop ?? 0
      setTutorial(next)
    }
    useImperativeHandle(ref, () => ({
      open(element) {
        trigger.current = element
        dialog.current?.showModal()
        dialog.current?.querySelector<HTMLElement>('h2')?.focus()
      },
    }))
    return <dialog ref={dialog} className={'document-dialog text-left' + (tutorial ? ' tutorial-dialog' : '')}
      aria-labelledby={tutorial ? tutorialHeadingId : headingId}
      onCancel={event => { if (tutorial) { event.preventDefault(); setTutorial(undefined) } }}
      onClose={() => {
        tutorialTrigger.current = null
        setTutorial(undefined)
        setVersion(current => current + 1)
        trigger.current?.focus({ preventScroll: true })
      }}>
      <div hidden={!!tutorial}>
        <button type="button" aria-label="Fechar formulário de contato" className="icon-button float-right"
          onClick={() => dialog.current?.close()}><X size={20} /></button>
        <ContactForm key={version} context={context} headingId={headingId} afterHeading={
          <div className="my-2 flex flex-col items-start gap-1">
            {value?.authenticated === false && <TutorialLink tutorial="account" onOpen={openTutorial} />}
            <TutorialLink tutorial="radio" onOpen={openTutorial} />
          </div>
        } />
      </div>
      {tutorial && <TutorialContent tutorial={tutorial} headingId={tutorialHeadingId} onClose={() => setTutorial(undefined)} />}
    </dialog>
  },
)
