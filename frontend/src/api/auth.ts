import { request } from './http'
import type { AuthResponse, User } from '@/types'

export const authApi = {
  register: (name: string, email: string, password: string) =>
    request<AuthResponse>('/auth/register', {
      method: 'POST',
      body: { name, email, password, device_name: 'web' },
    }),

  login: (email: string, password: string) =>
    request<AuthResponse>('/auth/login', {
      method: 'POST',
      body: { email, password, device_name: 'web' },
    }),

  logout: () => request<void>('/auth/logout', { method: 'POST' }),

  me: () => request<{ data: User }>('/me').then((r) => r.data),
}
