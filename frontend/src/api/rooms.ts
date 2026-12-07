import { request } from './http'
import type { CursorPage, Room, User } from '@/types'

export const roomsApi = {
  list: (options: { mine?: boolean; cursor?: string | null } = {}) =>
    request<CursorPage<Room>>('/rooms', {
      query: { mine: options.mine ? 1 : undefined, cursor: options.cursor, per_page: 50 },
    }),

  show: (id: number) => request<{ data: Room }>(`/rooms/${id}`).then((r) => r.data),

  create: (name: string, description: string | null) =>
    request<{ data: Room }>('/rooms', { method: 'POST', body: { name, description } }).then((r) => r.data),

  join: (id: number) => request<void>(`/rooms/${id}/join`, { method: 'POST' }),

  leave: (id: number) => request<void>(`/rooms/${id}/leave`, { method: 'POST' }),

  members: (id: number) => request<{ data: User[] }>(`/rooms/${id}/members`).then((r) => r.data),
}
