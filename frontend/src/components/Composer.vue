<script setup lang="ts">
import { nextTick, ref } from 'vue'

const props = defineProps<{ roomName: string; disabled?: boolean }>()
const emit = defineEmits<{ send: [body: string]; typing: [] }>()

const MAX = 2000
const body = ref('')
const textarea = ref<HTMLTextAreaElement>()

function resize() {
  const el = textarea.value
  if (!el) return
  el.style.height = 'auto'
  el.style.height = `${Math.min(el.scrollHeight, 160)}px`
}

function onInput() {
  resize()
  if (body.value.trim()) emit('typing')
}

async function submit() {
  const text = body.value.trim()
  if (!text || props.disabled || text.length > MAX) return
  emit('send', text)
  body.value = ''
  await nextTick()
  resize()
  textarea.value?.focus()
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    submit()
  }
}

defineExpose({ focus: () => textarea.value?.focus() })
</script>

<template>
  <form class="flex items-end gap-2 rounded-2xl bg-white p-2 ring-1 ring-mist-deep focus-within:ring-cobalt" @submit.prevent="submit">
    <label for="composer" class="sr-only">Mensagem para # {{ roomName }}</label>
    <textarea
      id="composer"
      ref="textarea"
      v-model="body"
      rows="1"
      :maxlength="MAX"
      :disabled="disabled"
      placeholder="Escreva uma mensagem"
      class="max-h-40 min-h-10 flex-1 resize-none bg-transparent px-2 py-2 outline-none placeholder:text-slate/70"
      @input="onInput"
      @keydown="onKeydown"
    />
    <button
      type="submit"
      :disabled="disabled || !body.trim()"
      class="rounded-xl bg-cobalt px-4 py-2 font-medium text-white transition-colors hover:bg-cobalt-deep disabled:opacity-40"
    >
      Enviar
    </button>
  </form>
</template>
