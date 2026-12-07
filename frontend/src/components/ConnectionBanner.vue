<script setup lang="ts">
import { computed } from 'vue'
import { connectionState } from '@/realtime/echo'

const text = computed(() => {
  switch (connectionState.value) {
    case 'reconnecting':
      return 'Conexão perdida. Reconectando… As mensagens que chegarem nesse meio-tempo aparecem quando voltar.'
    case 'offline':
      return 'Sem conexão em tempo real. Você ainda pode enviar; novas mensagens aparecem ao recarregar.'
    default:
      return ''
  }
})
</script>

<template>
  <div
    v-if="text"
    role="status"
    class="flex items-center gap-2 bg-signal-soft px-4 py-2 text-sm text-ink"
    :class="connectionState === 'offline' && 'bg-red-50'"
  >
    <span
      class="size-2 rounded-full"
      :class="connectionState === 'offline' ? 'bg-danger' : 'animate-pulse bg-signal'"
      aria-hidden="true"
    />
    {{ text }}
  </div>
</template>
