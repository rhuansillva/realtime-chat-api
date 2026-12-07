<script setup lang="ts">
</script>

<template>
  <main class="grid min-h-full lg:grid-cols-[1.1fr_1fr]">
    <section class="hidden flex-col justify-between bg-ink p-12 text-white lg:flex" aria-hidden="true">
      <p class="text-lg font-semibold tracking-tight">Realtime Chat</p>

      <div class="max-w-md space-y-3">
        <div class="flex items-center gap-2 text-sm text-white/60">
          <span class="flex -space-x-2">
            <span class="size-7 rounded-full bg-[#0f766e] ring-2 ring-signal ring-offset-2 ring-offset-ink" />
            <span class="size-7 rounded-full bg-[#9333ea] ring-2 ring-signal ring-offset-2 ring-offset-ink" />
            <span class="size-7 rounded-full bg-[#be185d] ring-2 ring-ink" />
          </span>
          2 pessoas online em #produto
        </div>
        <p class="w-fit rounded-2xl rounded-tl-md bg-white/10 px-4 py-2.5">A build nova já está em staging?</p>
        <p class="ml-auto w-fit rounded-2xl rounded-tr-md bg-cobalt px-4 py-2.5">Subiu agora. Pode testar.</p>
        <p class="text-sm text-signal">Bia está digitando…</p>
      </div>

      <p class="max-w-sm text-sm text-white/60">
        Salas com presença online, aviso de quem está digitando e mensagens entregues na hora, mesmo quando um
        servidor cai no meio da conversa.
      </p>
    </section>

    <section class="flex items-center justify-center p-6">
      <div class="w-full max-w-sm">
        <slot />
      </div>
    </section>
  </main>
</template>
