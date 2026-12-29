<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '../stores/auth'
import { safeNext } from '../lib/format'
import { isMockApi } from '../lib/api'

const route = useRoute()
const router = useRouter()
const auth = useAuth()

const email = ref('')
const password = ref('')
const submitting = ref(false)
const error = ref('')

async function submit() {
  error.value = ''
  if (email.value.trim() === '' || password.value === '') {
    error.value = 'Enter your email and password.'
    return
  }
  submitting.value = true
  try {
    await auth.login(email.value, password.value)
    router.push(safeNext(route.query.next))
  } catch (e) {
    error.value = e.message
  } finally {
    submitting.value = false
  }
}

async function loginDemo() {
  error.value = ''
  submitting.value = true
  try {
    await auth.login('demo@example.com', 'learn1234')
    router.push(safeNext(route.query.next))
  } catch (e) {
    error.value = e.message
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="page-container py-14 sm:py-20">
    <div class="mx-auto w-full max-w-[420px]">
      <h1 class="font-display text-[36px] font-semibold leading-[1.15] text-text">Sign in</h1>
      <p class="mt-2 text-muted">Sign in to buy a course or continue learning.</p>

      <form class="mt-8 space-y-5" novalidate @submit.prevent="submit">
        <div>
          <label for="login-email" class="field-label">Email</label>
          <input
            id="login-email"
            v-model.trim="email"
            type="email"
            class="field-input"
            autocomplete="email"
            required
          />
        </div>
        <div>
          <label for="login-password" class="field-label">Password</label>
          <input
            id="login-password"
            v-model="password"
            type="password"
            class="field-input"
            autocomplete="current-password"
            required
          />
        </div>
        <p v-if="error" role="alert" class="text-[14px] text-danger">{{ error }}</p>
        <button type="submit" class="btn btn-primary w-full" :disabled="submitting">
          {{ submitting ? 'Signing in…' : 'Sign in' }}
        </button>
      </form>

      <p class="mt-6 text-muted">
        New here?
        <RouterLink :to="{ name: 'register', query: route.query }" class="link">Create an account</RouterLink>
      </p>

      <div v-if="isMockApi" class="surface-panel mt-8 p-5">
        <h2 class="font-display text-[18px] font-semibold text-text">Demo account</h2>
        <p class="mt-1 text-[14px] text-muted">
          This preview runs on mock data in your browser. The demo learner already owns a course with saved progress,
          and no payment is charged at checkout.
        </p>
        <button type="button" class="btn btn-secondary mt-4 w-full" :disabled="submitting" @click="loginDemo">
          Sign in as demo learner
        </button>
        <p class="mt-3 text-[14px] text-muted">Email: demo@example.com, password: learn1234</p>
      </div>
    </div>
  </div>
</template>
