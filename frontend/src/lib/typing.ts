export interface TypingOptions {
  throttleMs?: number
  ttlMs?: number
}

export function createTypingSender(send: () => void, { throttleMs = 2000 }: TypingOptions = {}) {
  let last = Number.NEGATIVE_INFINITY
  return {
    notify(now = Date.now()) {
      if (now - last < throttleMs) return
      last = now
      send()
    },
    reset() {
      last = Number.NEGATIVE_INFINITY
    },
  }
}

export function createTypingTracker(onChange: (names: string[]) => void, { ttlMs = 3000 }: TypingOptions = {}) {
  const typers = new Map<number, { name: string; timer: ReturnType<typeof setTimeout> }>()
  const emit = () => onChange([...typers.values()].map((t) => t.name))

  return {
    typing(userId: number, name: string) {
      const existing = typers.get(userId)
      if (existing) clearTimeout(existing.timer)
      const timer = setTimeout(() => this.stop(userId), ttlMs)
      typers.set(userId, { name, timer })
      if (!existing) emit()
    },
    stop(userId: number) {
      const existing = typers.get(userId)
      if (!existing) return
      clearTimeout(existing.timer)
      typers.delete(userId)
      emit()
    },
    clear() {
      typers.forEach((t) => clearTimeout(t.timer))
      typers.clear()
      emit()
    },
  }
}
