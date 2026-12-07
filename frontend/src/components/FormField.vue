<script setup lang="ts">
defineProps<{ label: string; error?: string; id: string }>()
const model = defineModel<string>({ required: true })
defineOptions({ inheritAttrs: false })
</script>

<template>
  <div class="flex flex-col gap-1.5">
    <label :for="id" class="text-sm font-medium">{{ label }}</label>
    <input
      :id="id"
      v-model="model"
      v-bind="$attrs"
      :aria-invalid="!!error"
      :aria-describedby="error ? `${id}-error` : undefined"
      class="rounded-lg border border-mist-deep bg-white px-3 py-2.5 outline-none transition-colors placeholder:text-slate/60 focus:border-cobalt aria-invalid:border-danger"
    />
    <p v-if="error" :id="`${id}-error`" class="text-sm text-danger">{{ error }}</p>
  </div>
</template>
