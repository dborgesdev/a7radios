export const tutorials = {
  account: {
    label: 'Como criar uma conta?',
    title: 'Como criar sua conta na A7 Rádios',
    desktop: { id: '1254318987', hash: '4f092e6d9c', width: 16, height: 9 },
    mobile: { id: '1254323208', hash: 'ddc21dfb0b', width: 6, height: 13 },
  },
  radio: {
    label: 'Como cadastrar minha rádio?',
    title: 'Como cadastrar sua rádio na A7 Rádios',
    desktop: { id: '1254318988', hash: '5a7b22c3aa', width: 16, height: 9 },
    mobile: { id: '1254323209', hash: '97497fa3de', width: 4, height: 3 },
  },
} as const

export type TutorialId = keyof typeof tutorials
export const vimeoOrigin = 'https://player.vimeo.com'

export function videoUrl(video: { id: string; hash: string }) {
  return vimeoOrigin + '/video/' + video.id + '?' +
    new URLSearchParams({ h: video.hash, autopause: '0', player_id: '0', app_id: '58479' })
}
