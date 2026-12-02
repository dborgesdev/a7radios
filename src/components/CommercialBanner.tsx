import { ArrowRight, Star } from 'lucide-react'
import { Link } from 'react-router-dom'

export function CommercialBanner() {
  return <aside className="commercial-banner" aria-label="Destaques comerciais">
    <div className="shell commercial-banner-inner">
      <Star aria-hidden="true" className="commercial-star" fill="currentColor" size={20} />
      <p><strong>Destaque sua rádio!</strong><span>Amplie a visibilidade da sua emissora.</span></p>
      <Link className="button secondary" to="/destaque-sua-radio/">Conheça os planos <ArrowRight size={16} aria-hidden="true" /></Link>
    </div>
  </aside>
}

