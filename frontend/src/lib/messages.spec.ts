import { describe, expect, it } from 'vitest'
import { type ChatMessage, groupMessages, mergeMessages } from './messages'

const msg = (over: Partial<ChatMessage> & { clientMessageId: string }): ChatMessage => ({
  key: over.clientMessageId,
  id: null,
  body: 'oi',
  user: { id: 1, name: 'Ana' },
  createdAt: '2026-12-07T12:00:00Z',
  status: 'sent',
  ...over,
})

describe('mergeMessages', () => {
  it('ordena confirmadas por id e deixa pendentes no fim', () => {
    const result = mergeMessages(
      [msg({ clientMessageId: 'p', status: 'sending' })],
      [msg({ clientMessageId: 'b', id: 2 }), msg({ clientMessageId: 'a', id: 1 })],
    )
    expect(result.map((m) => m.clientMessageId)).toEqual(['a', 'b', 'p'])
  })

  it('confirma a mensagem otimista mantendo a key (o item não remonta)', () => {
    const pending = msg({ clientMessageId: 'x', status: 'sending', key: 'x' })
    const confirmed = msg({ clientMessageId: 'x', id: 10, key: 'x-from-server' })

    const result = mergeMessages([pending], [confirmed])

    expect(result).toHaveLength(1)
    expect(result[0]).toMatchObject({ id: 10, status: 'sent', key: 'x' })
  })

  it('deduplica o mesmo evento vindo do WS, do POST e do resync', () => {
    const event = msg({ clientMessageId: 'x', id: 10 })
    const result = mergeMessages(mergeMessages([event], [event]), [{ ...event }])
    expect(result).toHaveLength(1)
  })

  it('não rebaixa uma confirmada para pendente', () => {
    const confirmed = msg({ clientMessageId: 'x', id: 10 })
    const stale = msg({ clientMessageId: 'x', status: 'sending' })
    expect(mergeMessages([confirmed], [stale])[0]!.status).toBe('sent')
  })

  it('mesmo client_message_id de usuários diferentes são mensagens diferentes', () => {
    const result = mergeMessages(
      [msg({ clientMessageId: 'x', id: 1 })],
      [msg({ clientMessageId: 'x', id: 2, user: { id: 2, name: 'Bia' } })],
    )
    expect(result).toHaveLength(2)
  })
})

describe('groupMessages', () => {
  it('agrupa mensagens seguidas do mesmo autor em até 5 minutos', () => {
    const groups = groupMessages([
      msg({ clientMessageId: 'a', id: 1, createdAt: '2026-12-07T12:00:00Z' }),
      msg({ clientMessageId: 'b', id: 2, createdAt: '2026-12-07T12:03:00Z' }),
      msg({ clientMessageId: 'c', id: 3, createdAt: '2026-12-07T12:20:00Z' }),
      msg({ clientMessageId: 'd', id: 4, user: { id: 2, name: 'Bia' }, createdAt: '2026-12-07T12:21:00Z' }),
    ])
    expect(groups.map((g) => g.messages.length)).toEqual([2, 1, 1])
  })
})
