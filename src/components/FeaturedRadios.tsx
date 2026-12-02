import { Link } from 'react-router-dom'
import { RadioCards } from './RadioCards'
import type { Radio } from '../domain'

export function FeaturedRadios({ radios }: { radios: Radio[] }) {
  if (!radios.length) return null
  return <section className="shell content-section home-suggestions" aria-labelledby="sugestoes">
    <div className="section-heading"><h2 id="sugestoes">Rádios sugeridas</h2><p className="muted">Posições de destaque comercial</p></div>
    <RadioCards radios={radios} compactLocation suggested />
    <div className="suggestions-action"><Link className="button primary" to="/radios/">Ver todas as rádios</Link></div>
  </section>
}

