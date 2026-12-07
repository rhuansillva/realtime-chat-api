<script setup lang="ts">
const emit = defineEmits<{ 'open-rooms': [] }>()
</script>

<template>
  <div class="flex flex-1 flex-col items-center justify-center p-8 text-center">
    <h1 class="text-2xl font-semibold tracking-tight">Escolha uma sala para conversar</h1>
    <p class="mt-2 max-w-sm text-slate">
      Quem estiver na sala aparece com um anel âmbar no avatar. Para começar um assunto novo, crie uma sala.
    </p>
    <button class="mt-6 rounded-lg bg-cobalt px-4 py-2 font-medium text-white md:hidden" @click="emit('open-rooms')">
      Ver salas
    </button>
  </div>
</template>
