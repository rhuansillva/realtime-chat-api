<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Avatar from '@/components/Avatar.vue'
import ConnectionBanner from '@/components/ConnectionBanner.vue'
import CreateRoomDialog from '@/components/CreateRoomDialog.vue'
import { useAuthStore } from '@/stores/auth'
import { useRoomsStore } from '@/stores/rooms'

const auth = useAuthStore()
const rooms = useRoomsStore()
const route = useRoute()
const router = useRouter()

const creating = ref(false)
const drawerOpen = ref(false)
const activeId = computed(() => (route.params.id ? Number(route.params.id) : null))

onMounted(() => rooms.load())
watch(() => route.fullPath, () => (drawerOpen.value = false))

async function createRoom(name: string, description: string | null) {
  const room = await rooms.create(name, description)
  router.push(`/rooms/${room.id}`)
}

async function logout() {
  await auth.logout()
  router.replace('/login')
}
</script>

<template>
  <div class="flex h-full flex-col">
    <ConnectionBanner />

    <div class="flex min-h-0 flex-1">
      <div v-if="drawerOpen" class="fixed inset-0 z-30 bg-ink/40 md:hidden" @click="drawerOpen = false" />
      <aside
        class="fixed inset-y-0 left-0 z-40 flex w-72 flex-col bg-white transition-transform md:static md:translate-x-0"
        :class="drawerOpen ? 'translate-x-0' : '-translate-x-full'"
        aria-label="Salas"
      >
        <div class="flex items-center justify-between px-5 pt-5 pb-4">
          <p class="text-lg font-semibold tracking-tight">Salas</p>
          <button
            class="rounded-lg bg-cobalt px-3 py-1.5 text-sm font-medium text-white hover:bg-cobalt-deep"
            @click="creating = true"
          >
            Nova sala
          </button>
        </div>

        <div class="mx-5 grid grid-cols-2 rounded-lg bg-mist p-1 text-sm" role="tablist">
          <button
            role="tab"
            :aria-selected="!rooms.mineOnly"
            class="rounded-md py-1.5"
            :class="!rooms.mineOnly ? 'bg-white font-medium shadow-sm' : 'text-slate'"
            @click="rooms.load({ mine: false })"
          >
            Todas
          </button>
          <button
            role="tab"
            :aria-selected="rooms.mineOnly"
            class="rounded-md py-1.5"
            :class="rooms.mineOnly ? 'bg-white font-medium shadow-sm' : 'text-slate'"
            @click="rooms.load({ mine: true })"
          >
            Minhas
          </button>
        </div>

        <nav class="mt-3 min-h-0 flex-1 overflow-y-auto px-3 pb-3">
          <p v-if="rooms.error" class="px-2 py-3 text-sm text-danger">{{ rooms.error }}</p>
          <p v-else-if="!rooms.loading && rooms.rooms.length === 0" class="px-2 py-3 text-sm text-slate">
            {{ rooms.mineOnly ? 'Você ainda não entrou em nenhuma sala.' : 'Nenhuma sala ainda. Crie a primeira.' }}
          </p>
          <RouterLink
            v-for="room in rooms.rooms"
            :key="room.id"
            :to="`/rooms/${room.id}`"
            class="flex items-center justify-between rounded-lg px-3 py-2.5 hover:bg-mist"
            :class="activeId === room.id && 'bg-mist font-medium'"
            :aria-current="activeId === room.id ? 'page' : undefined"
          >
            <span class="truncate"># {{ room.name }}</span>
            <span class="ml-2 shrink-0 text-xs text-slate" :title="`${room.members_count} membros`">
              {{ room.is_member ? room.members_count : 'Entrar' }}
            </span>
          </RouterLink>
          <button
            v-if="rooms.nextCursor"
            class="w-full rounded-lg px-3 py-2 text-sm text-cobalt hover:bg-mist"
            @click="rooms.loadMore()"
          >
            Carregar mais salas
          </button>
        </nav>

        <div v-if="auth.user" class="flex items-center gap-3 border-t border-mist px-5 py-4">
          <Avatar :id="auth.user.id" :name="auth.user.name" size="sm" />
          <p class="min-w-0 flex-1 truncate text-sm font-medium">{{ auth.user.name }}</p>
          <button class="text-sm text-slate hover:text-ink" @click="logout">Sair</button>
        </div>
      </aside>

      <main class="flex min-w-0 flex-1 flex-col">
        <RouterView v-slot="{ Component }">
          <component :is="Component" @open-rooms="drawerOpen = true" />
        </RouterView>
      </main>
    </div>

    <CreateRoomDialog :open="creating" :submit="createRoom" @close="creating = false" />
  </div>
</template>
