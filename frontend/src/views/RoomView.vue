<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Avatar from '@/components/Avatar.vue'
import Composer from '@/components/Composer.vue'
import MembersPanel from '@/components/MembersPanel.vue'
import MessageList from '@/components/MessageList.vue'
import { useRoomChannel } from '@/composables/useRoomChannel'
import { typingLabel } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import { useRoomStore } from '@/stores/room'
import { useRoomsStore } from '@/stores/rooms'

const emit = defineEmits<{ 'open-rooms': [] }>()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const store = useRoomStore()
const rooms = useRoomsStore()

const roomId = computed(() => Number(route.params.id))
const ready = computed(() => !store.loading && store.room !== null && store.accessError === null)
const onlineIds = computed(() => new Set(store.online.map((m) => m.id)))
const showMembers = ref(window.matchMedia('(min-width: 1280px)').matches)
const joining = ref(false)
const actionError = ref('')

watch(roomId, (id) => store.open(id), { immediate: true })

const { notifyTyping, stopTyping } = useRoomChannel(
  computed(() => (ready.value ? roomId.value : null)),
  ready,
)

function send(body: string) {
  stopTyping()
  store.send(body, auth.user!)
}

async function join() {
  joining.value = true
  actionError.value = ''
  try {
    await rooms.join(roomId.value)
    await store.open(roomId.value)
  } catch (e) {
    actionError.value = (e as Error).message
  } finally {
    joining.value = false
  }
}

async function leave() {
  try {
    await rooms.leave(roomId.value)
    router.push('/')
  } catch (e) {
    actionError.value = (e as Error).message
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1">
    <section class="flex min-w-0 flex-1 flex-col">
      <header class="flex items-center gap-3 border-b border-mist-deep bg-mist px-4 py-3 md:px-8">
        <button class="-ml-1 rounded-lg p-1.5 hover:bg-mist-deep md:hidden" aria-label="Abrir salas" @click="emit('open-rooms')">
          <svg class="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M3 5h14v2H3zm0 4h14v2H3zm0 4h14v2H3z" /></svg>
        </button>
        <div class="min-w-0 flex-1">
          <h1 class="truncate text-lg font-semibold tracking-tight"># {{ store.room?.name ?? '…' }}</h1>
          <p v-if="store.room?.description" class="truncate text-sm text-slate">{{ store.room.description }}</p>
        </div>

        <template v-if="ready">
          <button
            class="flex items-center gap-2 rounded-lg px-2 py-1 hover:bg-mist-deep"
            :aria-expanded="showMembers"
            aria-controls="members-panel"
            @click="showMembers = !showMembers"
          >
            <span class="flex -space-x-1">
              <Avatar v-for="m in store.online.slice(0, 4)" :id="m.id" :key="m.id" :name="m.name" online size="sm" />
            </span>
            <span class="text-sm whitespace-nowrap text-slate">{{ store.online.length }} online</span>
          </button>
          <button class="shrink-0 rounded-lg px-2 py-1.5 text-sm text-slate hover:bg-mist-deep hover:text-ink sm:px-3" @click="leave">
            <span class="sm:hidden">Sair</span><span class="hidden sm:inline">Sair da sala</span>
          </button>
        </template>
      </header>

      <div v-if="store.loading" class="flex flex-1 items-center justify-center text-slate">Carregando conversa…</div>

      <div v-else-if="store.accessError === 'forbidden'" class="flex flex-1 flex-col items-center justify-center p-8 text-center">
        <h2 class="text-xl font-semibold tracking-tight">Você ainda não está nesta sala</h2>
        <p class="mt-2 max-w-sm text-slate">Entre para ver o histórico, quem está online e conversar.</p>
        <button
          class="mt-6 rounded-lg bg-cobalt px-5 py-2.5 font-medium text-white hover:bg-cobalt-deep disabled:opacity-60"
          :disabled="joining"
          @click="join"
        >
          {{ joining ? 'Entrando…' : 'Entrar na sala' }}
        </button>
        <p v-if="actionError" class="mt-3 text-sm text-danger">{{ actionError }}</p>
      </div>

      <div v-else-if="store.accessError === 'not_found'" class="flex flex-1 items-center justify-center p-8 text-slate">
        Esta sala não existe mais.
      </div>

      <div v-else-if="store.error" class="flex flex-1 flex-col items-center justify-center gap-3 p-8 text-center">
        <p class="text-danger">{{ store.error }}</p>
        <button class="rounded-lg bg-white px-4 py-2 ring-1 ring-mist-deep" @click="store.open(roomId)">Tentar de novo</button>
      </div>

      <template v-else-if="ready">
        <MessageList
          :messages="store.messages"
          :current-user-id="auth.user!.id"
          :online="onlineIds"
          :has-more="store.hasMore"
          :loading-older="store.loadingOlder"
          @load-older="store.loadOlder()"
          @retry="store.retry"
          @discard="store.discard"
        />
        <div class="px-4 pb-4 md:px-8">
          <div class="mx-auto max-w-3xl">
            <p class="h-6 px-2 text-sm" aria-live="polite">
              <span v-if="store.typing.length" class="font-medium text-[#a8650b]">{{ typingLabel(store.typing) }}</span>
            </p>
            <Composer :room-name="store.room!.name" @send="send" @typing="notifyTyping" />
            <p v-if="actionError" class="mt-2 text-sm text-danger">{{ actionError }}</p>
          </div>
        </div>
      </template>
    </section>

    <MembersPanel
      v-if="ready && showMembers"
      id="members-panel"
      class="hidden border-l border-mist-deep lg:flex"
      :members="store.members"
      :online="store.online"
      :current-user-id="auth.user!.id"
    />
  </div>
</template>
