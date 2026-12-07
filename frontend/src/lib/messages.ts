import type { Message } from '@/types'

export interface ChatMessage {
  key: string
  id: number | null
  clientMessageId: string
  body: string
  user: { id: number; name: string }
  createdAt: string
  status: 'sending' | 'sent' | 'failed'
  error?: string
}

export function fromServer(message: Message, fallbackName = 'Alguém'): ChatMessage {
  return {
    key: message.client_message_id,
    id: message.id,
    clientMessageId: message.client_message_id,
    body: message.body,
    user: { id: message.user.id, name: message.user.name ?? fallbackName },
    createdAt: message.created_at,
    status: 'sent',
  }
}

export function mergeMessages(current: ChatMessage[], incoming: ChatMessage[]): ChatMessage[] {
  const byKey = new Map<string, ChatMessage>()
  const keyOf = (m: ChatMessage) => `${m.user.id}:${m.clientMessageId}`

  for (const m of current) byKey.set(keyOf(m), m)

  for (const m of incoming) {
    const existing = byKey.get(keyOf(m))
    if (!existing) {
      byKey.set(keyOf(m), m)
      continue
    }
    if (m.status === 'sent' || existing.status !== 'sent') {
      byKey.set(keyOf(m), { ...m, key: existing.key, user: { ...m.user, name: m.user.name || existing.user.name } })
    }
  }

  const all = [...byKey.values()]
  const sent = all.filter((m) => m.id !== null && m.status === 'sent').sort((a, b) => a.id! - b.id!)
  const unsent = all.filter((m) => m.status !== 'sent')

  const seenIds = new Set<number>()
  const uniqueSent = sent.filter((m) => !seenIds.has(m.id!) && seenIds.add(m.id!))

  return [...uniqueSent, ...unsent]
}

export interface MessageGroup {
  key: string
  user: ChatMessage['user']
  day: string
  messages: ChatMessage[]
}

const GROUP_WINDOW_MS = 5 * 60 * 1000

export function groupMessages(messages: ChatMessage[]): MessageGroup[] {
  const groups: MessageGroup[] = []

  for (const m of messages) {
    const last = groups.at(-1)
    const lastMessage = last?.messages.at(-1)
    const day = m.createdAt.slice(0, 10)
    const sameBlock =
      last &&
      lastMessage &&
      last.user.id === m.user.id &&
      last.day === day &&
      new Date(m.createdAt).getTime() - new Date(lastMessage.createdAt).getTime() < GROUP_WINDOW_MS

    if (sameBlock) last.messages.push(m)
    else groups.push({ key: m.key, user: m.user, day, messages: [m] })
  }

  return groups
}
