import { onScopeDispose, watch, type Ref } from 'vue'
import { createTypingSender, createTypingTracker } from '@/lib/typing'
import { getEcho, onReconnect } from '@/realtime/echo'
import { useAuthStore } from '@/stores/auth'
import { useRoomStore } from '@/stores/room'
import type { Message, PresenceMember } from '@/types'

export function useRoomChannel(roomId: Ref<number | null>, enabled: Ref<boolean>) {
  const auth = useAuthStore()
  const store = useRoomStore()
  const tracker = createTypingTracker((names) => (store.typing = names))
  let sender: ReturnType<typeof createTypingSender> | null = null
  let joined: string | null = null
  let subscriptions = 0
  let resyncTimer: ReturnType<typeof setTimeout> | undefined

  function resync(): void {
    store.resync().catch(() => {})
    clearTimeout(resyncTimer)
    resyncTimer = setTimeout(() => store.resync().catch(() => {}), 2000)
  }

  function leave(): void {
    if (joined && auth.token) getEcho(auth.token).leave(joined)
    joined = null
    sender = null
    subscriptions = 0
    tracker.clear()
    clearTimeout(resyncTimer)
  }

  function join(id: number): void {
    const echo = getEcho(auth.token!)
    const name = `room.${id}`
    joined = name

    const channel = echo
      .join(name)
      .here((members: PresenceMember[]) => {
        store.setOnline(members)
        if (++subscriptions > 1) resync()
      })
      .joining((member: PresenceMember) => store.memberJoined(member))
      .leaving((member: PresenceMember) => {
        store.memberLeft(member)
        tracker.stop(member.id)
      })
      .listen('.message.sent', (message: Message) => {
        store.receive(message)
        tracker.stop(message.user.id)
      })
      .listenForWhisper('typing', (event: { id: number; name: string }) => {
        if (event.id !== auth.user?.id) tracker.typing(event.id, event.name)
      })

    sender = createTypingSender(() =>
      channel.whisper('typing', { id: auth.user!.id, name: auth.user!.name }),
    )
  }

  watch(
    [roomId, enabled],
    ([id, on]) => {
      leave()
      if (id !== null && on && auth.token) join(id)
    },
    { immediate: true },
  )

  const stopReconnect = onReconnect(() => {
    if (joined) resync()
  })

  onScopeDispose(() => {
    leave()
    stopReconnect()
  })

  return {
    notifyTyping: () => sender?.notify(),
    stopTyping: () => sender?.reset(),
  }
}
