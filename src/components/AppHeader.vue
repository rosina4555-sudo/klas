<script setup>
import { useRouter } from 'vue-router'
import { LogOut } from 'lucide-vue-next'
import ThemeToggle from './ThemeToggle.vue'
import { useAuth } from '../stores/auth'

const auth = useAuth()
const router = useRouter()

async function signOut() {
  await auth.logout()
  router.push('/')
}
</script>

<template>
  <header class="border-b border-line">
    <div class="page-container flex h-16 items-center justify-between gap-2">
      <RouterLink to="/" class="font-display text-[22px] font-bold leading-none text-text" aria-label="Klas home">
        Klas<span class="text-primary">.</span>
      </RouterLink>

      <nav aria-label="Main" class="flex items-center gap-1 sm:gap-2">
        <RouterLink
          v-if="auth.isLoggedIn.value"
          :to="{ name: 'learning' }"
          class="btn btn-quiet px-2 sm:px-3"
        >
          My learning
        </RouterLink>
        <ThemeToggle />
        <button
          v-if="auth.isLoggedIn.value"
          type="button"
          class="btn btn-secondary w-11 px-0 sm:w-auto sm:px-3"
          aria-label="Sign out"
          @click="signOut"
        >
          <LogOut :size="18" aria-hidden="true" />
          <span class="hidden sm:inline">Sign out</span>
        </button>
        <RouterLink v-else :to="{ name: 'login' }" class="btn btn-primary">Sign in</RouterLink>
      </nav>
    </div>
  </header>
</template>
