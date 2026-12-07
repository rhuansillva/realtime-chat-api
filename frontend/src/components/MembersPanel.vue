<script setup lang="ts">
import { computed } from 'vue'
import Avatar from '@/components/Avatar.vue'
import type { PresenceMember, User } from '@/types'

const props = defineProps<{ members: User[]; online: PresenceMember[]; currentUserId: number }>()

const sorted = computed(() => {
  const onlineIds = new Set(props.online.map((m) => m.id))
  const all = new Map<number, { id: number; name: string; online: boolean }>()
  for (const m of [...props.members, ...props.online]) all.set(m.id, { id: m.id, name: m.name, online: onlineIds.has(m.id) })
  return [...all.values()].sort((a, b) => Number(b.online) - Number(a.online) || a.name.localeCompare(b.name))
})
const onlineCount = computed(() => sorted.value.filter((m) => m.online).length)
</script>

<template>
  <aside class="flex w-64 flex-col bg-white" aria-label="Membros da sala">
    <div class="px-5 pt-5 pb-3">
      <p class="font-semibold tracking-tight">Membros</p>
      <p class="text-sm text-slate">{{ onlineCount }} de {{ sorted.length }} online agora</p>
    </div>
    <ul class="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 pb-4">
      <li v-for="member in sorted" :key="member.id" class="flex items-center gap-3 rounded-lg px-2 py-1.5">
        <Avatar :id="member.id" :name="member.name" :online="member.online" size="sm" />
        <span class="truncate text-sm" :class="!member.online && 'text-slate'">
          {{ member.name }}<span v-if="member.id === currentUserId" class="text-slate"> (você)</span>
        </span>
      </li>
    </ul>
  </aside>
</template>
