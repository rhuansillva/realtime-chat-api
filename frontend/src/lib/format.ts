const time = new Intl.DateTimeFormat('pt-BR', { hour: '2-digit', minute: '2-digit' })
const longDay = new Intl.DateTimeFormat('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' })

export function formatTime(iso: string): string {
  return time.format(new Date(iso))
}

export function formatDay(isoDay: string, now = new Date()): string {
  const date = new Date(`${isoDay}T12:00:00`)
  const today = now.toISOString().slice(0, 10)
  const yesterday = new Date(now.getTime() - 86_400_000).toISOString().slice(0, 10)

  if (isoDay === today) return 'Hoje'
  if (isoDay === yesterday) return 'Ontem'
  return longDay.format(date)
}

export function typingLabel(names: string[]): string {
  if (names.length === 0) return ''
  if (names.length === 1) return `${names[0]} está digitando…`
  if (names.length === 2) return `${names[0]} e ${names[1]} estão digitando…`
  return `${names[0]} e mais ${names.length - 1} estão digitando…`
}
