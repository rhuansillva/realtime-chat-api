export interface User {
  id: number
  name: string
  email?: string
  joined_at?: string
}

export interface Room {
  id: number
  name: string
  description: string | null
  owner_id: number
  members_count?: number
  is_member?: boolean
  channel: string
  created_at: string
}

export interface Message {
  id: number
  room_id: number
  client_message_id: string
  body: string
  user: { id: number; name?: string }
  created_at: string
}

export interface MessagePage {
  data: Message[]
  meta: { next_before: number | null; has_more: boolean }
}

export interface CursorPage<T> {
  data: T[]
  meta: { next_cursor: string | null }
}

export interface AuthResponse {
  token: string
  token_type: 'Bearer'
  user: User
}

export interface PresenceMember {
  id: number
  name: string
}
