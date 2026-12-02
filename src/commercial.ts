export type CommercialPlan = {
  id: number
  name: string
  description: string
  price: string
  duration: string
  benefits: string[]
  recommended: boolean
}

export type Commercial = { banner: boolean; phone: string; plans: CommercialPlan[] }

export function whatsapp(phone: string, message: string) {
  return 'https://wa.me/' + phone + '?text=' + encodeURIComponent(message)
}

