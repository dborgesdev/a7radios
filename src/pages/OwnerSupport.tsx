import { useOutletContext } from 'react-router-dom'
import { ContactForm } from '../components/ContactForm'
import { PageHero } from '../components/PageHero'
import { PartnershipBannerLink } from '../components/PartnershipBannerDialog'
import { TutorialLink } from '../components/TutorialDialog'
import type { OwnerOutlet } from './Owner'

export function OwnerSupport() {
  const { radios } = useOutletContext<OwnerOutlet>()
  return <>
    <PageHero variant="account" eyebrow="Minha conta" title="Central de suporte"
      description="Precisa de ajuda com suas rádios ou com a utilização da plataforma? Entre em contato com nossa equipe.">
      <div className="partnership-links"><TutorialLink tutorial="radio" /><PartnershipBannerLink /></div>
    </PageHero>
    <div className="shell page">
      <section className="form-panel max-w-2xl">
        {radios.error && <p role="status">Não foi possível carregar a lista de rádios.</p>}
        <ContactForm context={{ origin: 'support', radios: radios.data?.map(
          radio => ({ id: radio.id, name: radio.draft.name }),
        ) ?? [] }} />
      </section>
    </div>
  </>
}
