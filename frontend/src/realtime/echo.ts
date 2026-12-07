import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { ref } from 'vue'

export type ConnectionState = 'connecting' | 'connected' | 'reconnecting' | 'offline'

export const connectionState = ref<ConnectionState>('connecting')

const reconnectListeners = new Set<() => void>()

let echo: Echo<'reverb'> | null = null

export function getEcho(token: string): Echo<'reverb'> {
  if (echo) return echo

  const https = window.location.protocol === 'https:'
  const port = Number(window.location.port || (https ? 443 : 80))

  echo = new Echo({
    broadcaster: 'reverb',
    Pusher,
    key: import.meta.env.VITE_REVERB_APP_KEY ?? 'chat-key',
    wsHost: window.location.hostname,
    wsPort: port,
    wssPort: port,
    forceTLS: https,
    enabledTransports: ['ws', 'wss'],
    authEndpoint: '/api/broadcasting/auth',
    auth: { headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } },
  })

  let wasConnected = false
  echo.connector.pusher.connection.bind(
    'state_change',
    ({ current }: { previous: string; current: string }) => {
      if (current === 'connected') {
        connectionState.value = 'connected'
        if (wasConnected) reconnectListeners.forEach((listener) => listener())
        wasConnected = true
      } else if (current === 'connecting') {
        connectionState.value = wasConnected ? 'reconnecting' : 'connecting'
      } else if (current === 'unavailable' || current === 'failed' || current === 'disconnected') {
        connectionState.value = wasConnected ? 'reconnecting' : 'offline'
        if (current === 'failed') connectionState.value = 'offline'
      }
    },
  )

  return echo
}

export function onReconnect(listener: () => void): () => void {
  reconnectListeners.add(listener)
  return () => reconnectListeners.delete(listener)
}

export function disconnectEcho(): void {
  echo?.disconnect()
  echo = null
  connectionState.value = 'connecting'
}
