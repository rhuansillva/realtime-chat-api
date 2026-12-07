<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import Avatar from '@/components/Avatar.vue'
import { formatDay, formatTime } from '@/lib/format'
import { type ChatMessage, groupMessages } from '@/lib/messages'

const props = defineProps<{
  messages: ChatMessage[]
  currentUserId: number
  online: Set<number>
  hasMore: boolean
  loadingOlder: boolean
}>()
const emit = defineEmits<{ loadOlder: []; retry: [key: string]; discard: [key: string] }>()

const scroller = ref<HTMLElement>()
const groups = computed(() => groupMessages(props.messages))

function nearBottom(): boolean {
  const el = scroller.value
  return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 120
}

watch(
  () => [props.messages[0]?.key, props.messages.at(-1)?.key] as const,
  async ([firstKey, lastKey], previous) => {
    const el = scroller.value
    if (!el) return
    const [prevFirst, prevLast] = previous ?? []
    const prepended = prevFirst !== undefined && firstKey !== prevFirst && lastKey === prevLast
    const mine = props.messages.at(-1)?.user.id === props.currentUserId
    const stick = prevLast === undefined || nearBottom() || (mine && lastKey !== prevLast)
    const heightBefore = el.scrollHeight
    const topBefore = el.scrollTop

    await nextTick()
    if (prepended) el.scrollTop = topBefore + (el.scrollHeight - heightBefore)
    else if (stick) el.scrollTop = el.scrollHeight
  },
  { flush: 'pre' },
)

function onScroll() {
  if (scroller.value && scroller.value.scrollTop < 120 && props.hasMore && !props.loadingOlder) emit('loadOlder')
}

const showDay = (index: number) => index === 0 || groups.value[index - 1]!.day !== groups.value[index]!.day
</script>

<template>
  <div ref="scroller" class="flex min-h-0 flex-1 flex-col overflow-y-auto px-4 py-6 md:px-8" @scroll.passive="onScroll">
    <div class="flex-1" aria-hidden="true" />
    <p v-if="loadingOlder" class="pb-4 text-center text-sm text-slate">Carregando mensagens anteriores…</p>
    <p v-else-if="!hasMore && messages.length" class="pb-6 text-center text-sm text-slate">Início da conversa</p>

    <ol class="mx-auto flex max-w-3xl flex-col" aria-live="polite" aria-relevant="additions">
      <li v-for="(group, index) in groups" :key="group.key">
        <p v-if="showDay(index)" class="my-4 text-center text-xs font-medium text-slate">{{ formatDay(group.day) }}</p>

        <div class="mt-3 flex gap-3" :class="group.user.id === currentUserId && 'flex-row-reverse'">
          <Avatar
            v-if="group.user.id !== currentUserId"
            :id="group.user.id"
            :name="group.user.name"
            :online="online.has(group.user.id)"
            size="sm"
          />
          <div class="flex min-w-0 flex-col gap-1" :class="group.user.id === currentUserId ? 'items-end' : 'items-start'">
            <p class="flex items-baseline gap-2 px-1 text-xs">
              <span v-if="group.user.id !== currentUserId" class="font-semibold text-ink">{{ group.user.name }}</span>
              <time class="text-slate" :datetime="group.messages[0]!.createdAt">{{ formatTime(group.messages[0]!.createdAt) }}</time>
            </p>
            <div v-for="message in group.messages" :key="message.key" class="flex max-w-[min(36rem,85vw)] flex-col">
              <p
                class="rounded-2xl px-4 py-2 break-words whitespace-pre-wrap"
                :class="[
                  group.user.id === currentUserId ? 'rounded-tr-md bg-cobalt text-white' : 'rounded-tl-md bg-white',
                  message.status === 'sending' && 'opacity-60',
                  message.status === 'failed' && 'bg-red-50! text-ink! ring-1 ring-danger',
                ]"
              >
                {{ message.body }}
              </p>
              <p v-if="message.status === 'sending'" class="px-1 pt-0.5 text-right text-xs text-slate">Enviando…</p>
              <p v-else-if="message.status === 'failed'" class="px-1 pt-1 text-right text-xs text-danger">
                {{ message.error }}
                <button class="ml-2 font-medium underline" @click="emit('retry', message.key)">Tentar de novo</button>
                <button class="ml-2 text-slate underline" @click="emit('discard', message.key)">Descartar</button>
              </p>
            </div>
          </div>
        </div>
      </li>
    </ol>

    <p v-if="!messages.length" class="mt-24 text-center text-slate">Nenhuma mensagem ainda. Diga oi.</p>
  </div>
</template>
