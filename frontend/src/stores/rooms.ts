import { defineStore } from 'pinia'
import { ref } from 'vue'
import { roomsApi } from '@/api/rooms'
import type { Room } from '@/types'

export const useRoomsStore = defineStore('rooms', () => {
  const rooms = ref<Room[]>([])
  const mineOnly = ref(false)
  const nextCursor = ref<string | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function load(options: { mine?: boolean } = {}): Promise<void> {
    if (options.mine !== undefined) mineOnly.value = options.mine
    loading.value = true
    error.value = null
    try {
      const page = await roomsApi.list({ mine: mineOnly.value })
      rooms.value = page.data
      nextCursor.value = page.meta.next_cursor
    } catch (e) {
      error.value = (e as Error).message
    } finally {
      loading.value = false
    }
  }

  async function loadMore(): Promise<void> {
    if (!nextCursor.value || loading.value) return
    loading.value = true
    try {
      const page = await roomsApi.list({ mine: mineOnly.value, cursor: nextCursor.value })
      rooms.value.push(...page.data.filter((r) => !rooms.value.some((x) => x.id === r.id)))
      nextCursor.value = page.meta.next_cursor
    } finally {
      loading.value = false
    }
  }

  async function create(name: string, description: string | null): Promise<Room> {
    const room = await roomsApi.create(name, description)
    rooms.value.unshift({ ...room, is_member: true, members_count: room.members_count ?? 1 })
    return room
  }

  function patch(id: number, changes: Partial<Room>): void {
    const room = rooms.value.find((r) => r.id === id)
    if (room) Object.assign(room, changes)
  }

  async function join(id: number): Promise<void> {
    await roomsApi.join(id)
    const room = rooms.value.find((r) => r.id === id)
    patch(id, { is_member: true, members_count: (room?.members_count ?? 0) + (room?.is_member ? 0 : 1) })
  }

  async function leave(id: number): Promise<void> {
    await roomsApi.leave(id)
    const room = rooms.value.find((r) => r.id === id)
    if (mineOnly.value) rooms.value = rooms.value.filter((r) => r.id !== id)
    else patch(id, { is_member: false, members_count: Math.max(0, (room?.members_count ?? 1) - 1) })
  }

  return { rooms, mineOnly, nextCursor, loading, error, load, loadMore, create, join, leave, patch }
})
