import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { authApi } from '@/api/auth'
import { setToken, setUnauthorizedHandler } from '@/api/http'
import { disconnectEcho } from '@/realtime/echo'
import type { AuthResponse, User } from '@/types'

const STORAGE_KEY = 'chat.token'

export const useAuthStore = defineStore('auth', () => {
  const token = ref<string | null>(localStorage.getItem(STORAGE_KEY))
  const user = ref<User | null>(null)
  const isAuthenticated = computed(() => token.value !== null)

  setToken(token.value)
  setUnauthorizedHandler(() => clear())

  function apply(response: AuthResponse): void {
    token.value = response.token
    user.value = response.user
    localStorage.setItem(STORAGE_KEY, response.token)
    setToken(response.token)
  }

  function clear(): void {
    token.value = null
    user.value = null
    localStorage.removeItem(STORAGE_KEY)
    setToken(null)
    disconnectEcho()
  }

  async function login(email: string, password: string): Promise<void> {
    apply(await authApi.login(email, password))
  }

  async function register(name: string, email: string, password: string): Promise<void> {
    apply(await authApi.register(name, email, password))
  }

  async function logout(): Promise<void> {
    try {
      await authApi.logout()
    } finally {
      clear()
    }
  }

  async function restore(): Promise<void> {
    if (!token.value || user.value) return
    try {
      user.value = await authApi.me()
    } catch {
      clear()
    }
  }

  return { token, user, isAuthenticated, login, register, logout, restore, clear }
})
