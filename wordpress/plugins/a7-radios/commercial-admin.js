document.querySelectorAll('[data-a7-confirm]').forEach(button => {
  button.addEventListener('click', event => {
    if (!window.confirm(button.dataset.a7Confirm)) event.preventDefault()
  })
})

const form = document.querySelector('.a7-commerce-form [name="starts"]')?.form
if (form) {
  const { kind, plan_id: plan, price, starts, ends } = form.elements
  const summary = form.querySelector('.a7-commerce-summary')
  summary.hidden = false
  const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })
  const date = value => value ? value.split('-').reverse().join('/') : '—'
  let generatedEnd = ''
  const update = (change) => {
    const courtesy = kind?.value === 'courtesy'
    const choice = plan.selectedOptions[0]
    plan.disabled = price.disabled = courtesy
    plan.required = !courtesy
    const selected = !courtesy && Boolean(choice?.dataset.duration)
    if (selected && change) price.value = choice.dataset.price
    const canReplaceEnd = !ends.value || ends.value === generatedEnd
    generatedEnd = ''
    if (selected && starts.value) {
      const start = new Date(starts.value + 'T00:00:00Z')
      const duration = Number(choice.dataset.duration)
      if (choice.dataset.unit === 'months') {
        const day = start.getUTCDate()
        start.setUTCDate(1)
        start.setUTCMonth(start.getUTCMonth() + duration)
        const last = new Date(start)
        last.setUTCMonth(last.getUTCMonth() + 1, 0)
        start.setUTCDate(Math.min(day, last.getUTCDate()))
      } else start.setUTCDate(start.getUTCDate() + duration)
      start.setUTCDate(start.getUTCDate() - 1)
      if (Number.isFinite(start.getTime())) generatedEnd = start.toISOString().slice(0, 10)
    }
    if (canReplaceEnd) ends.value = generatedEnd
    ends.min = starts.value
    const rawPrice = price.value.trim() || price.defaultValue || choice?.dataset.price || ''
    const valid = /^\d{1,9}(?:[.,]\d{1,2})?$/.test(rawPrice)
    const dayCount = starts.value && ends.value ? Math.round((Date.parse(ends.value) - Date.parse(starts.value)) / 86400000) + 1 : 0
    const values = {
      radio: form.querySelector('[data-a7-radio]').textContent,
      kind: courtesy ? 'Cortesia' : 'Contratação comercial',
      plan: selected ? choice.textContent : '—',
      price: courtesy ? 'Gratuito' : valid ? money.format(Number(rawPrice.replace(',', '.'))) : '—',
      starts: date(starts.value),
      ends: ends.value ? date(ends.value) : courtesy ? 'Sem prazo' : '—',
      duration: dayCount > 0 ? dayCount + (dayCount === 1 ? ' dia de exibição' : ' dias de exibição') : '—',
    }
    for (const [key, value] of Object.entries(values)) {
      const element = summary.querySelector('[data-a7-summary="' + key + '"]')
      if (element.textContent !== value) element.textContent = value
    }
  }
  plan.addEventListener('change', () => update(true))
  starts.addEventListener('change', () => update(false))
  kind?.addEventListener('change', () => update(true))
  price.addEventListener('input', () => update(false))
  ends.addEventListener('change', () => update(false))
  update(false)
}

