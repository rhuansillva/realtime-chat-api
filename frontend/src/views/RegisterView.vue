<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { ValidationError } from '@/api/http'
import AuthShell from '@/components/AuthShell.vue'
import FormField from '@/components/FormField.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()

const name = ref('')
const email = ref('')
const password = ref('')
const errors = ref<Record<string, string | undefined>>({})
const message = ref('')
const busy = ref(false)

async function submit() {
  busy.value = true
  errors.value = {}
  message.value = ''
  try {
    await auth.register(name.value, email.value, password.value)
    router.replace('/')
  } catch (e) {
    if (e instanceof ValidationError) {
      errors.value = { name: e.first('name'), email: e.first('email'), password: e.first('password') }
    } else {
      message.value = (e as Error).message
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AuthShell>
    <h1 class="text-2xl font-semibold tracking-tight">Criar conta</h1>
    <p class="mt-1 text-slate">Leva alguns segundos. Depois é só escolher uma sala.</p>

    <form class="mt-8 space-y-4" novalidate @submit.prevent="submit">
      <FormField id="name" v-model="name" label="Nome" autocomplete="name" required :error="errors.name" />
      <FormField id="email" v-model="email" label="Email" type="email" autocomplete="email" required :error="errors.email" />
      <FormField
        id="password"
        v-model="password"
        label="Senha"
        type="password"
        autocomplete="new-password"
        placeholder="Pelo menos 8 caracteres"
        required
        :error="errors.password"
      />
      <p v-if="message" role="alert" class="text-sm text-danger">{{ message }}</p>
      <button
        type="submit"
        :disabled="busy"
        class="w-full rounded-lg bg-cobalt px-4 py-2.5 font-medium text-white transition-colors hover:bg-cobalt-deep disabled:opacity-60"
      >
        {{ busy ? 'Criando conta…' : 'Criar conta' }}
      </button>
    </form>

    <p class="mt-6 text-sm text-slate">
      Já tem conta?
      <RouterLink to="/login" class="font-medium text-cobalt underline-offset-2 hover:underline">Entrar</RouterLink>
    </p>
  </AuthShell>
</template>
