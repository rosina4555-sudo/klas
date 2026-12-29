<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '../stores/auth'
import { safeNext } from '../lib/format'

const route = useRoute()
const router = useRouter()
const auth = useAuth()

const name = ref('')
const email = ref('')
const password = ref('')
const submitting = ref(false)
const error = ref('')

async function submit() {
  error.value = ''
  if (name.value.trim() === '' || email.value.trim() === '' || password.value === '') {
    error.value = 'Fill in your name, email and password.'
    return
  }
  if (password.value.length < 8) {
    error.value = 'Use at least 8 characters for your password.'
    return
  }
  submitting.value = true
  try {
    await auth.register(name.value, email.value, password.value)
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
      <h1 class="font-display text-[36px] font-semibold leading-[1.15] text-text">Create an account</h1>
      <p class="mt-2 text-muted">You need an account to buy a course and keep your progress.</p>

      <form class="mt-8 space-y-5" novalidate @submit.prevent="submit">
        <div>
          <label for="register-name" class="field-label">Full name</label>
          <input
            id="register-name"
            v-model.trim="name"
            type="text"
            class="field-input"
            autocomplete="name"
            required
          />
        </div>
        <div>
          <label for="register-email" class="field-label">Email</label>
          <input
            id="register-email"
            v-model.trim="email"
            type="email"
            class="field-input"
            autocomplete="email"
            required
          />
        </div>
        <div>
          <label for="register-password" class="field-label">Password</label>
          <input
            id="register-password"
            v-model="password"
            type="password"
            class="field-input"
            autocomplete="new-password"
            aria-describedby="register-password-hint"
            required
          />
          <p id="register-password-hint" class="mt-1 text-[14px] text-muted">Use at least 8 characters.</p>
        </div>
        <p v-if="error" role="alert" class="text-[14px] text-danger">{{ error }}</p>
        <button type="submit" class="btn btn-primary w-full" :disabled="submitting">
          {{ submitting ? 'Creating account…' : 'Create account' }}
        </button>
      </form>

      <p class="mt-6 text-muted">
        Already have an account?
        <RouterLink :to="{ name: 'login', query: route.query }" class="link">Sign in</RouterLink>
      </p>
    </div>
  </div>
</template>
