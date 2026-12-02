import { Check, LayoutGrid, MessageCircle, RadioTower, Sparkles, Star } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { useApi } from '../api'
import { WhatsAppIcon } from '../components/WhatsAppIcon'
import { useAuth } from '../auth'
import { whatsapp, type Commercial } from '../commercial'
import { radioPath, type OwnRadio } from '../domain'


const benefits = [
  [LayoutGrid, 'Presença na seção exclusiva de rádios sugeridas.'],
  [Star, 'Identificação visual de destaque.'],
  [RadioTower, 'Maior exposição na página inicial do portal.'],
  [MessageCircle, 'Contratação e renovação diretamente pelo WhatsApp.'],
] as const

const steps = [
  [LayoutGrid, 'Escolha seu plano', 'Selecione o período de destaque ideal para sua emissora.'],
  [MessageCircle, 'Fale conosco', 'Entre em contato pelo WhatsApp para combinar a contratação.'],
  [Sparkles, 'Entre em destaque', 'Após a confirmação do pagamento, sua rádio receberá o destaque pelo período contratado.'],
] as const

export function CommercialPlans() {
  const { value } = useAuth()
  const [params] = useSearchParams()
  const id = params.get('radio') ?? ''
  const result = useApi<Commercial>('/commercial')
  const owner = useApi<OwnRadio>(value?.nonce && /^\d+$/.test(id) ? '/me/radios/' + id : null, value?.nonce)
  const radio = owner.data
  const radioName = radio?.publishedName ?? radio?.draft.name
  const url = radio?.status === 'approved' ? new URL(radioPath(radio.slug), window.location.origin).href : ''
  const config = result.data
  const contact = config && whatsapp(config.phone, 'Olá! Gostaria de consultar as condições para destacar minha rádio no A7 Rádios.')
  return <>
    <header className="page-hero page-hero-commercial"><div className="shell page-hero-inner commercial-hero-copy">
      <p className="hero-label">Destaque sua emissora</p>
      <div className="page-hero-title"><h1>Sua rádio em destaque para mais ouvintes.</h1></div>
      <p className="page-hero-description">Amplie a visibilidade da sua emissora no A7 Rádios e apareça entre as rádios sugeridas na página inicial do portal.</p>
      <a className="button primary" href="#planos">Conheça os planos</a>
    </div></header>
    <div className="shell page commercial-page">
      <section className="content-section" aria-labelledby="beneficios">
        <h2 id="beneficios">O que sua emissora ganha</h2>
        <ul className="commercial-benefits">{benefits.map(([Icon, benefit]) => <li key={benefit}><Icon aria-hidden="true" size={21} />{benefit}</li>)}</ul>
        <p className="commercial-rotation">Quando há mais rádios destacadas do que posições disponíveis, a exibição é rotativa. A contratação não reserva posição fixa na grade.</p>
      </section>
      <section id="planos" className="content-section" aria-labelledby="planos-titulo">
        <h2 id="planos-titulo">Escolha o plano ideal para sua rádio</h2>
        {radioName && <p>Emissora selecionada: <strong>{radioName}</strong></p>}
        {result.loading && <p role="status">Carregando planos…</p>}
        {result.error && <p role="alert">Não foi possível consultar os planos agora.</p>}
        {config?.plans.length ? <div className="commercial-grid commercial-plan-grid">{config.plans.map(plan => {
          const message = radioName
            ? 'Olá! Gostaria de contratar o plano ' + plan.name + ' para destacar a rádio ' + radioName + ' no A7 Rádios, no valor de ' + plan.price + ', com duração de ' + plan.duration + '. Podemos combinar a contratação?' + (url ? '\n' + url : '')
            : 'Olá! Conheci os planos de destaque pelo portal A7 Rádios e tenho interesse em contratar o plano ' + plan.name + ', com duração de ' + plan.duration + ', no valor de ' + plan.price + '. Gostaria de saber como proceder.'
          return <article key={plan.id} className={'commercial-card commercial-plan' + (plan.recommended ? ' commercial-recommended' : '')}>
            {plan.recommended && <p className="commercial-chip"><Star size={15} fill="currentColor" aria-hidden="true" /> Recomendado</p>}
            <h3>{plan.name}</h3><p>{plan.description}</p><p className="commercial-plan-rate"><strong className="commercial-price">{plan.price}</strong><br />{plan.duration}</p>
            {plan.benefits.length > 0 && <ul>{plan.benefits.map((benefit, index) => <li key={index}><Check size={17} aria-hidden="true" />{benefit}</li>)}</ul>}
            <a className="button primary" href={whatsapp(config.phone, message)} target="_blank" rel="noopener noreferrer">Contratar pelo WhatsApp <WhatsAppIcon /></a>
          </article>
        })}</div> : contact && <a className="button primary" href={contact} target="_blank" rel="noopener noreferrer">Consultar condições pelo WhatsApp</a>}
      </section>
      <section className="content-section" aria-labelledby="processo">
        <h2 id="processo">Como funciona</h2>
        <ol className="commercial-steps">{steps.map(([Icon, title, description], index) => <li key={title}>
          <div className="commercial-step-label"><Icon size={21} aria-hidden="true" /><span>Etapa {index + 1}</span></div>
          <h3>{title}</h3><p>{description}</p>
        </li>)}</ol>
      </section>
      {contact && <section className="commercial-final"><div><h2>Pronto para destacar sua rádio?</h2><p>Converse com a equipe sobre o período de destaque da sua emissora.</p></div>
        <a className="button primary" href={contact} target="_blank" rel="noopener noreferrer">Conversar pelo WhatsApp <WhatsAppIcon /></a></section>}
    </div>
  </>
}

