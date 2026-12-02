import { RadioTower, Star } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useApi } from '../api'
import { WhatsAppIcon } from '../components/WhatsAppIcon'
import { useAuth } from '../auth'
import { whatsapp, type Commercial } from '../commercial'
import { Empty } from '../components/RadioCards'
import { OwnerRadioImage } from '../components/OwnerRadioImage'
import { PageHero } from '../components/PageHero'
import { radioPath, type OwnRadio } from '../domain'

const tones: Record<string, string> = { Ativo: 'active', 'Cortesia ativa': 'courtesy', Agendado: 'scheduled', Vencido: 'expired', 'Próximo do vencimento': 'notice', Encerrado: 'closed' }

type Feature = {
  status: string
  plan: string
  starts: string
  ends: string | null
  metric: { views: number; partial: boolean } | null
  renewable: boolean
  closedOn?: string | null
  daysRemaining?: number | null
  progress?: number | null
  metricsEnabled?: boolean
}

export function OwnerFeatures() {
  const { value } = useAuth()
  const result = useApi<{ radio: OwnRadio; feature: Feature | null }[]>(value?.nonce ? '/me/features' : null, value?.nonce)
  const config = useApi<Commercial>('/commercial')
  return <>
    <PageHero variant="account" eyebrow="Minha conta" title="Destaques" description="Acompanhe a vigência e renove o destaque das suas emissoras." />
    <section className="shell page" aria-label="Destaques das minhas rádios">
      {result.loading && <p role="status">Carregando destaques…</p>}
      {result.error && <p role="alert">{result.error}</p>}
      {result.data?.length === 0 && <Empty>Cadastre uma rádio para acompanhar suas opções de destaque.</Empty>}
      <div className="commercial-grid owner-feature-grid">{result.data?.map(({ radio, feature }) => {
        const name = radio.publishedName ?? radio.draft.name
        const renewal = feature?.renewable && config.data && whatsapp(config.data.phone,
          'Olá! Sou responsável pela rádio ' + name + ', cadastrada no A7 Rádios. Gostaria de renovar o destaque da minha emissora. Plano atual: ' + feature.plan + (feature.ends ? '. Último dia de exibição: ' + feature.ends : '') + '.')
        return <article key={radio.id} className="commercial-card owner-feature-card">
          <div className="owner-radio">
            {radio.imagePath && value?.nonce && <OwnerRadioImage path={radio.imagePath} nonce={value.nonce} />}
            <div><p className="commercial-chip" data-tone={tones[feature?.status ?? ''] ?? 'closed'}><Star size={15} aria-hidden="true" /> {feature?.status ?? 'Sem destaque'}</p><h2>{name}</h2></div>
          </div>
          {feature && <>
            <dl className="owner-feature-dates">
              <div><dt>Plano</dt><dd>{feature.plan}</dd></div>
              <div><dt>Início</dt><dd>{feature.starts}</dd></div>
              <div><dt>{feature.closedOn ? 'Último dia previsto' : 'Último dia de exibição'}</dt><dd>{feature.ends ?? 'Sem prazo'}</dd></div>
              {feature.closedOn && <div><dt>Encerrado em</dt><dd>{feature.closedOn}</dd></div>}
            </dl>
            {feature.daysRemaining != null && feature.progress != null && <div className="owner-feature-progress">
              <p>{feature.daysRemaining === 0 ? 'Último dia de exibição' : feature.daysRemaining === 1 ? 'Falta 1 dia' : 'Faltam ' + feature.daysRemaining + ' dias'}</p>
              <progress aria-label="Progresso da vigência" value={feature.progress} max={100} />
            </div>}
            {feature.metricsEnabled && <p>Visualizações da página durante o destaque · <strong>{feature.metric?.views.toLocaleString('pt-BR') ?? 'Indisponível'}</strong>{feature.metric?.partial && ' (parcial)'}</p>}
          </>}
          {radio.status === 'approved' && <div className="actions">
            <Link className="button secondary" to={radioPath(radio.slug)} state={{ fromSuggestion: true }}><RadioTower size={17} aria-hidden="true" /> Ver rádio</Link>
            {renewal
            ? <a className="button primary" href={renewal} target="_blank" rel="noopener noreferrer"><WhatsAppIcon /> Renovar destaque</a>
            : (!feature || feature.status === 'Vencido' || feature.status === 'Encerrado') && <Link className="button primary" to={'/destaque-sua-radio/?radio=' + radio.id}>{feature ? 'Contratar novamente' : 'Destacar minha rádio'}</Link>}</div>}
        </article>
      })}</div>
    </section>
  </>
}

