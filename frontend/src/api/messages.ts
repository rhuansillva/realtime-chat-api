import { request } from './http'
import type { Message, MessagePage } from '@/types'

export const messagesApi = {
  history: (roomId: number, before?: number | null, limit = 50) =>
    request<MessagePage>(`/rooms/${roomId}/messages`, { query: { before, limit } }),

  send: (roomId: number, body: string, clientMessageId: string) =>
    request<{ data: Message }>(`/rooms/${roomId}/messages`, {
      method: 'POST',
      body: { body, client_message_id: clientMessageId },
    }).then((r) => r.data),
}
