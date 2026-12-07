import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { ApiError, RateLimitError } from '@/api/http'
import { messagesApi } from '@/api/messages'
import { roomsApi } from '@/api/rooms'
import { useRoomsStore } from '@/stores/rooms'
import { type ChatMessage, fromServer, mergeMessages } from '@/lib/messages'
import type { Message, PresenceMember, Room, User } from '@/types'

export const useRoomStore = defineStore('room', () => {
  const room = ref<Room | null>(null)
  const messages = ref<ChatMessage[]>([])
  const hasMore = ref(false)
  const loading = ref(false)
  const loadingOlder = ref(false)
  const accessError = ref<'forbidden' | 'not_found' | null>(null)
  const error = ref<string | null>(null)
  const online = ref<PresenceMember[]>([])
  const typing = ref<string[]>([])
  const members = ref<User[]>([])

  const oldestId = computed(() => messages.value.find((m) => m.id !== null)?.id ?? null)
  const nameOf = (userId: number) =>
    online.value.find((m) => m.id === userId)?.name ?? members.value.find((m) => m.id === userId)?.name

  function reset(): void {
    room.value = null
    messages.value = []
    hasMore.value = false
    accessError.value = null
    error.value = null
    online.value = []
    typing.value = []
    members.value = []
  }

  function addServerMessages(list: Message[]): void {
    messages.value = mergeMessages(
      messages.value,
      list.map((m) => fromServer(m, nameOf(m.user.id))),
    )
  }

  async function open(roomId: number): Promise<void> {
    reset()
    loading.value = true
    try {
      room.value = await roomsApi.show(roomId)
      const page = await messagesApi.history(roomId)
      addServerMessages(page.data)
      hasMore.value = page.meta.has_more
      members.value = await roomsApi.members(roomId)
      useRoomsStore().patch(roomId, { members_count: members.value.length, is_member: true })
    } catch (e) {
      if (e instanceof ApiError && e.status === 403) accessError.value = 'forbidden'
      else if (e instanceof ApiError && e.status === 404) accessError.value = 'not_found'
      else error.value = (e as Error).message
    } finally {
      loading.value = false
    }
  }

  async function loadOlder(): Promise<void> {
    if (!room.value || !hasMore.value || loadingOlder.value) return
    loadingOlder.value = true
    try {
      const page = await messagesApi.history(room.value.id, oldestId.value)
      addServerMessages(page.data)
      hasMore.value = page.meta.has_more
    } finally {
      loadingOlder.value = false
    }
  }

  async function resync(): Promise<void> {
    if (!room.value) return
    const page = await messagesApi.history(room.value.id)
    addServerMessages(page.data)
  }

  function receive(message: Message): void {
    if (message.room_id !== room.value?.id) return
    addServerMessages([message])
  }

  async function deliver(pending: ChatMessage): Promise<void> {
    try {
      const saved = await messagesApi.send(room.value!.id, pending.body, pending.clientMessageId)
      addServerMessages([saved])
    } catch (e) {
      const reason =
        e instanceof RateLimitError
          ? `Limite de mensagens atingido. Tente em ${e.retryAfter} s.`
          : (e as Error).message
      messages.value = messages.value.map((m) =>
        m.key === pending.key ? { ...m, status: 'failed', error: reason } : m,
      )
    }
  }

  async function send(body: string, author: User): Promise<void> {
    if (!room.value) return
    const clientMessageId = crypto.randomUUID()
    const pending: ChatMessage = {
      key: clientMessageId,
      id: null,
      clientMessageId,
      body,
      user: { id: author.id, name: author.name },
      createdAt: new Date().toISOString(),
      status: 'sending',
    }
    messages.value = mergeMessages(messages.value, [pending])
    await deliver(pending)
  }

  async function retry(key: string): Promise<void> {
    const failed = messages.value.find((m) => m.key === key && m.status === 'failed')
    if (!failed) return
    const pending = { ...failed, status: 'sending' as const, error: undefined }
    messages.value = messages.value.map((m) => (m.key === key ? pending : m))
    await deliver(pending)
  }

  function discard(key: string): void {
    messages.value = messages.value.filter((m) => !(m.key === key && m.status === 'failed'))
  }

  function setOnline(list: PresenceMember[]): void {
    online.value = [...list].sort((a, b) => a.name.localeCompare(b.name))
  }

  function memberJoined(member: PresenceMember): void {
    if (!online.value.some((m) => m.id === member.id)) setOnline([...online.value, member])
    if (!members.value.some((m) => m.id === member.id)) {
      members.value.push(member)
      if (room.value) useRoomsStore().patch(room.value.id, { members_count: members.value.length })
    }
  }

  function memberLeft(member: PresenceMember): void {
    online.value = online.value.filter((m) => m.id !== member.id)
  }

  return {
    room, messages, hasMore, loading, loadingOlder, accessError, error, online, typing, members,
    open, reset, loadOlder, resync, receive, send, retry, discard, setOnline, memberJoined, memberLeft,
  }
})
