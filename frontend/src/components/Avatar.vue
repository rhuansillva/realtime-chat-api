<script setup lang="ts">
import { computed } from 'vue'
import { avatarColor, initials } from '@/lib/avatar'

const props = withDefaults(defineProps<{ id: number; name: string; online?: boolean; size?: 'sm' | 'md' }>(), {
  online: false,
  size: 'md',
})

const style = computed(() => ({ backgroundColor: avatarColor(props.id) }))
</script>

<template>
  <span
    class="relative inline-grid shrink-0 place-items-center rounded-full font-semibold text-white select-none"
    :class="[size === 'sm' ? 'size-7 text-[11px]' : 'size-9 text-xs', online && 'ring-2 ring-signal ring-offset-2 ring-offset-white']"
    :style="style"
    :title="name"
    aria-hidden="true"
  >
    {{ initials(name) }}
  </span>
</template>
