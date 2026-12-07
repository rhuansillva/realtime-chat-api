import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createTypingSender, createTypingTracker } from './typing'

describe('createTypingSender', () => {
  it('avisa no máximo uma vez a cada 2 s', () => {
    const send = vi.fn()
    const sender = createTypingSender(send)

    sender.notify(0)
    sender.notify(500)
    sender.notify(1999)
    sender.notify(2000)

    expect(send).toHaveBeenCalledTimes(2)
  })

  it('reset permite avisar de novo na hora (ex.: depois de enviar)', () => {
    const send = vi.fn()
    const sender = createTypingSender(send)
    sender.notify(0)
    sender.reset()
    sender.notify(10)
    expect(send).toHaveBeenCalledTimes(2)
  })
})

describe('createTypingTracker', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  it('mostra quem digita e esconde após 3 s sem novos avisos', () => {
    const onChange = vi.fn()
    const tracker = createTypingTracker(onChange)

    tracker.typing(2, 'Bia')
    expect(onChange).toHaveBeenLastCalledWith(['Bia'])

    vi.advanceTimersByTime(2500)
    tracker.typing(2, 'Bia')
    vi.advanceTimersByTime(2500)
    expect(onChange).toHaveBeenLastCalledWith(['Bia'])

    vi.advanceTimersByTime(600)
    expect(onChange).toHaveBeenLastCalledWith([])
  })

  it('some na hora quando a mensagem da pessoa chega', () => {
    const onChange = vi.fn()
    const tracker = createTypingTracker(onChange)
    tracker.typing(2, 'Bia')
    tracker.typing(3, 'Caio')
    tracker.stop(2)
    expect(onChange).toHaveBeenLastCalledWith(['Caio'])
  })
})
