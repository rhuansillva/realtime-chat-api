import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { RateLimitError } from '@/api/http'
import { messagesApi } from '@/api/messages'
import { useRoomStore } from './room'
import type { Message, Room } from '@/types'

vi.mock('@/api/messages', () => ({ messagesApi: { history: vi.fn(), send: vi.fn() } }))

const author = { id: 1, name: 'Ana' }
const room: Room = { id: 7, name: 'geral', description: null, owner_id: 1, channel: 'presence-room.7', created_at: '' }
const serverMessage = (over: Partial<Message> = {}): Message => ({
  id: 100,
  room_id: 7,
  client_message_id: 'cid',
  body: 'oi',
  user: { id: 1, name: 'Ana' },
  created_at: '2026-12-07T12:00:00Z',
  ...over,
})

describe('room store: envio otimista', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(messagesApi.send).mockReset()
  })

  function storeWithRoom() {
    const store = useRoomStore()
    store.room = room
    return store
  }

  it('mostra como "enviando" e confirma com a resposta do servidor', async () => {
    const store = storeWithRoom()
    let resolve!: (m: Message) => void
    vi.mocked(messagesApi.send).mockImplementation(
      (_room, body, cid) => new Promise((r) => (resolve = () => r(serverMessage({ body, client_message_id: cid })))),
    )

    const sending = store.send('oi', author)
    expect(store.messages).toHaveLength(1)
    expect(store.messages[0]!.status).toBe('sending')

    resolve(serverMessage())
    await sending
    expect(store.messages).toHaveLength(1)
    expect(store.messages[0]).toMatchObject({ status: 'sent', id: 100 })
  })

  it('o evento WS que chega antes da resposta do POST não duplica', async () => {
    const store = storeWithRoom()
    vi.mocked(messagesApi.send).mockImplementation(async (_room, body, cid) => {
      store.receive(serverMessage({ body, client_message_id: cid }))
      return serverMessage({ body, client_message_id: cid })
    })

    await store.send('oi', author)
    expect(store.messages).toHaveLength(1)
  })

  it('falha marca a mensagem e o retry reenvia com o MESMO client_message_id', async () => {
    const store = storeWithRoom()
    vi.mocked(messagesApi.send).mockRejectedValueOnce(new RateLimitError(30))

    await store.send('oi', author)
    const failed = store.messages[0]!
    expect(failed.status).toBe('failed')
    expect(failed.error).toContain('30 s')

    vi.mocked(messagesApi.send).mockImplementation(async (_r, body, cid) => serverMessage({ body, client_message_id: cid }))
    await store.retry(failed.key)

    const firstCid = vi.mocked(messagesApi.send).mock.calls[0]![2]
    const retryCid = vi.mocked(messagesApi.send).mock.calls[1]![2]
    expect(retryCid).toBe(firstCid)
    expect(store.messages[0]!.status).toBe('sent')
  })

  it('ignora eventos de outra sala', () => {
    const store = storeWithRoom()
    store.receive(serverMessage({ room_id: 99 }))
    expect(store.messages).toHaveLength(0)
  })
})
