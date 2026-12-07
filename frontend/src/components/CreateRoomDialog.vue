<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { ValidationError } from '@/api/http'
import FormField from '@/components/FormField.vue'

const props = defineProps<{ open: boolean; submit: (name: string, description: string | null) => Promise<void> }>()
const emit = defineEmits<{ close: [] }>()

const dialog = ref<HTMLDialogElement>()
const name = ref('')
const description = ref('')
const error = ref<string>()
const busy = ref(false)

watch(
  () => props.open,
  async (open) => {
    await nextTick()
    if (open) {
      name.value = ''
      description.value = ''
      error.value = undefined
      dialog.value?.showModal()
    } else {
      dialog.value?.close()
    }
  },
)

async function onSubmit() {
  busy.value = true
  error.value = undefined
  try {
    await props.submit(name.value.trim(), description.value.trim() || null)
    emit('close')
  } catch (e) {
    error.value = e instanceof ValidationError ? e.first('name') : (e as Error).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <dialog
    ref="dialog"
    class="m-auto w-full max-w-md rounded-2xl p-0 text-ink shadow-2xl backdrop:bg-ink/40"
    aria-labelledby="create-room-title"
    @close="emit('close')"
  >
    <form class="space-y-4 p-6" @submit.prevent="onSubmit">
      <h2 id="create-room-title" class="text-lg font-semibold tracking-tight">Nova sala</h2>
      <FormField id="room-name" v-model="name" label="Nome" maxlength="80" required placeholder="Ex.: produto" :error="error" />
      <FormField id="room-description" v-model="description" label="Descrição (opcional)" maxlength="255" />
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" class="rounded-lg px-4 py-2 text-slate hover:bg-mist" @click="emit('close')">Cancelar</button>
        <button
          type="submit"
          :disabled="busy || !name.trim()"
          class="rounded-lg bg-cobalt px-4 py-2 font-medium text-white hover:bg-cobalt-deep disabled:opacity-60"
        >
          {{ busy ? 'Criando…' : 'Criar sala' }}
        </button>
      </div>
    </form>
  </dialog>
</template>
