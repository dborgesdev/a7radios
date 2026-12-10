import { Minus, Plus } from 'lucide-react'
import faq from '../../wordpress/plugins/a7-radios/home-faq.json'
import { TutorialLink } from './TutorialDialog'

export function HomeFaq() {
  return <section className="home-faq" aria-labelledby="faq-title">
    <div className="shell">
      <header className="text-center">
        <p className="eyebrow justify-center">{faq.eyebrow}</p>
        <h2 id="faq-title">{faq.title}</h2>
        <p className="muted">{faq.intro}</p>
      </header>
      <div className="faq-list mx-auto max-w-3xl">
        {faq.items.map(({ question, answer, tutorial }) => <details key={question}>
          <summary>
            {question}
            <Plus className="faq-expand" size={18} aria-hidden="true" />
            <Minus className="faq-collapse" size={18} aria-hidden="true" />
          </summary>
          <div className="faq-answer">
            <p>{answer}</p>
            {(tutorial === 'account' || tutorial === 'radio') && <TutorialLink tutorial={tutorial} label="Assistir ao tutorial" />}
          </div>
        </details>)}
      </div>
    </div>
  </section>
}
