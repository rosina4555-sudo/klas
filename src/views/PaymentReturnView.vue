<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { Check, CircleAlert, LoaderCircle } from 'lucide-vue-next'
import StatusMessage from '../components/StatusMessage.vue'
import { api } from '../lib/api'
import { useAuth } from '../stores/auth'

const route = useRoute()
const auth = useAuth()

const reference = computed(() => String(route.query.reference || ''))
// confirming | pending | paid | failed | refunded | error
const state = ref('confirming')
const order = ref(null)
const errorMessage = ref('')
let timer = null
let attempts = 0
let stopped = false

async function check(manual = false) {
  clearTimeout(timer)
  if (stopped) return
  if (reference.value === '') {
    state.value = 'error'
    errorMessage.value = 'This page needs an order reference. Open My learning to see your courses.'
    return
  }
  if (manual) attempts = 0
  state.value = 'confirming'

  try {
    const data = await api(`/api/orders/${encodeURIComponent(reference.value)}`)
    if (stopped) return
    order.value = data.order
    const status = data.order.status
    if (status === 'paid') {
      state.value = 'paid'
    } else if (status === 'failed') {
      state.value = 'failed'
    } else if (status === 'refunded') {
      state.value = 'refunded'
    } else {
      attempts += 1
      if (attempts >= 20) {
        state.value = 'pending'
      } else {
        timer = setTimeout(check, 2500)
      }
    }
  } catch (e) {
    if (stopped) return
    state.value = 'error'
    errorMessage.value = e.message
  }
}

onMounted(async () => {
  await auth.init()
  check()
})

onBeforeUnmount(() => {
  stopped = true
  clearTimeout(timer)
})
</script>

<template>
  <div class="page-container py-16 sm:py-24">
    <div class="mx-auto max-w-[520px]">
      <!-- Confirming: the redirect back is not proof. We wait for the server. -->
      <div v-if="state === 'confirming'" class="flex flex-col items-start gap-3" role="status" aria-live="polite">
        <LoaderCircle :size="28" aria-hidden="true" class="spin text-primary" />
        <h1 class="font-display text-[36px] font-semibold leading-[1.15] text-text">Confirming payment</h1>
        <p class="max-w-[46ch] text-muted">
          We are checking your payment with Paystack. This page will update on its own. Do not pay again.
        </p>
        <p v-if="order" class="text-[14px] text-muted">Order reference: {{ order.reference }}</p>
      </div>

      <div v-else-if="state === 'pending'" class="flex flex-col items-start gap-3">
        <LoaderCircle :size="28" aria-hidden="true" class="text-muted" />
        <h1 class="font-display text-[36px] font-semibold leading-[1.15] text-text">Still waiting for confirmation</h1>
        <p class="max-w-[46ch] text-muted">
          Your payment has not been confirmed yet. If you paid, it can take a minute. Check again below.
        </p>
        <div class="mt-2 flex flex-wrap gap-3">
          <button type="button" class="btn btn-primary" @click="check(true)">Check again</button>
          <RouterLink :to="{ name: 'learning' }" class="btn btn-secondary">Go to My learning</RouterLink>
        </div>
      </div>

      <div v-else-if="state === 'paid'" class="flex flex-col items-start gap-3">
        <Check :size="28" aria-hidden="true" class="text-primary" />
        <h1 class="font-display text-[36px] font-semibold leading-[1.15] text-text">Payment confirmed</h1>
        <p class="max-w-[46ch] text-muted">
          You now own
          <span v-if="order?.course" class="font-semibold text-text">{{ order.course.title }}</span
          >. Start with the first lesson, or continue where you left off.
        </p>
        <div class="mt-2 flex flex-wrap gap-3">
          <RouterLink
            v-if="order?.course"
            :to="{ name: 'lesson', params: { slug: order.course.slug } }"
            class="btn btn-primary"
          >
            Start course
          </RouterLink>
          <RouterLink :to="{ name: 'learning' }" class="btn btn-secondary">Go to My learning</RouterLink>
        </div>
      </div>

      <div v-else-if="state === 'failed'" class="flex flex-col items-start gap-3">
        <CircleAlert :size="28" aria-hidden="true" class="text-danger" />
        <h1 class="font-display text-[36px] font-semibold leading-[1.15] text-text">Payment failed</h1>
        <p class="max-w-[46ch] text-muted">
          Your payment did not go through, so you were not charged and the course is still locked. Return to
          checkout and try again.
        </p>
        <div class="mt-2 flex flex-wrap gap-3">
          <RouterLink
            v-if="order?.course"
            :to="{ name: 'checkout', params: { slug: order.course.slug } }"
            class="btn btn-primary"
          >
            Try checkout again
          </RouterLink>
          <RouterLink :to="{ name: 'learning' }" class="btn btn-secondary">Go to My learning</RouterLink>
        </div>
      </div>

      <div v-else-if="state === 'refunded'" class="flex flex-col items-start gap-3">
        <CircleAlert :size="28" aria-hidden="true" class="text-muted" />
        <h1 class="font-display text-[36px] font-semibold leading-[1.15] text-text">This order was refunded</h1>
        <p class="max-w-[46ch] text-muted">
          Access to this course has ended. You can buy it again at any time.
        </p>
        <div class="mt-2 flex flex-wrap gap-3">
          <RouterLink
            v-if="order?.course"
            :to="{ name: 'course', params: { slug: order.course.slug } }"
            class="btn btn-primary"
          >
            View course
          </RouterLink>
          <RouterLink :to="{ name: 'learning' }" class="btn btn-secondary">Go to My learning</RouterLink>
        </div>
      </div>

      <StatusMessage v-else tone="error" title="Could not check this payment." :message="errorMessage">
        <button type="button" class="btn btn-primary" @click="check(true)">Try again</button>
        <RouterLink :to="{ name: 'learning' }" class="btn btn-secondary">Go to My learning</RouterLink>
      </StatusMessage>
    </div>
  </div>
</template>
