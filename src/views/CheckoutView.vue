<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, Check, CreditCard, Smartphone } from 'lucide-vue-next'
import StatusMessage from '../components/StatusMessage.vue'
import { api, isMockApi } from '../lib/api'
import { formatPrice, lessonMeta } from '../lib/format'
import { useAuth } from '../stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuth()

const course = ref(null)
const loading = ref(true)
const notFound = ref(false)
const loadError = ref('')

const order = ref(null)
const paymentMethod = ref('card')
const paying = ref(false)
const confirming = ref(false)
const payError = ref('')

const slug = computed(() => String(route.params.slug || ''))
const price = computed(() => (course.value ? formatPrice(course.value.price_pesewas, course.value.currency) : ''))

async function load() {
  loading.value = true
  loadError.value = ''
  notFound.value = false
  order.value = null
  payError.value = ''
  try {
    const data = await api(`/api/courses/${encodeURIComponent(slug.value)}`)
    course.value = data.course
  } catch (e) {
    if (e.status === 404) notFound.value = true
    else loadError.value = e.message
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  await auth.init()
  load()
})

watch(slug, load)

async function pay() {
  payError.value = ''
  paying.value = true
  try {
    const result = await api('/api/orders', {
      method: 'POST',
      body: { course_slug: slug.value, payment_method: paymentMethod.value },
    })
    if (result.mode === 'paystack' && result.authorization_url) {
      // Hand over to Paystack. Access is granted only after the server confirms the payment.
      window.location.assign(result.authorization_url)
      return
    }
    order.value = result
  } catch (e) {
    if (e.code === 'already_owned') {
      await load()
    } else {
      payError.value = e.message
    }
  } finally {
    paying.value = false
  }
}

async function confirmTest() {
  if (!order.value) return
  confirming.value = true
  payError.value = ''
  try {
    await api(`/api/orders/${encodeURIComponent(order.value.reference)}/test-confirm`, { method: 'POST' })
    router.push({ name: 'payment-confirm', query: { reference: order.value.reference } })
  } catch (e) {
    payError.value = e.message
  } finally {
    confirming.value = false
  }
}
</script>

<template>
  <div class="page-container py-8 sm:py-10">
    <RouterLink
      :to="{ name: 'course', params: { slug } }"
      class="inline-flex min-h-[44px] items-center gap-1.5 text-[14px] font-semibold text-muted hover:text-primary"
    >
      <ArrowLeft :size="16" aria-hidden="true" />
      Back to course
    </RouterLink>

    <h1 class="mt-2 font-display text-[36px] font-semibold leading-[1.15] text-text">Checkout</h1>

    <div v-if="loading" class="mt-8 grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,1fr)_360px]" aria-hidden="true">
      <div>
        <div class="skeleton h-6 w-1/4"></div>
        <div class="mt-4 flex gap-4">
          <div class="skeleton aspect-video w-32 rounded-[10px]"></div>
          <div class="flex-1">
            <div class="skeleton h-5 w-2/3"></div>
            <div class="skeleton mt-2 h-4 w-1/3"></div>
          </div>
        </div>
        <div class="skeleton mt-10 h-6 w-1/3"></div>
        <div class="skeleton mt-4 h-5 w-1/2"></div>
      </div>
      <div class="skeleton h-56 w-full rounded-[10px]"></div>
      <span class="sr-only">Loading checkout</span>
    </div>

    <StatusMessage v-else-if="notFound" title="This course does not exist." message="It may have been removed.">
      <RouterLink :to="{ name: 'home' }" class="btn btn-primary">Browse courses</RouterLink>
    </StatusMessage>

    <StatusMessage v-else-if="loadError" tone="error" title="Could not load checkout." :message="loadError">
      <button type="button" class="btn btn-primary" @click="load">Try again</button>
    </StatusMessage>

    <div v-else-if="course" class="mt-8 grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,1fr)_360px]">
      <div class="min-w-0">
        <section aria-labelledby="course-heading">
          <h2 id="course-heading" class="font-display text-[22px] font-semibold text-text">Your course</h2>
          <div class="mt-4 flex gap-4">
            <img
              :src="course.cover_path"
              :alt="`Cover of ${course.title}`"
              width="1200"
              height="675"
              class="aspect-video w-28 shrink-0 rounded-[10px] border border-line object-cover sm:w-36"
            />
            <div class="min-w-0">
              <p class="font-display text-[18px] font-semibold leading-[1.15] text-text">{{ course.title }}</p>
              <p class="mt-1 text-muted">{{ course.instructor_name }}</p>
              <p class="mt-1 text-[14px] text-muted">
                {{ lessonMeta(course.lesson_count, course.total_duration_seconds) }}
              </p>
            </div>
          </div>
        </section>

        <section v-if="!course.owned" class="mt-10 border-t border-line pt-8" aria-labelledby="method-heading">
          <h2 id="method-heading" class="font-display text-[22px] font-semibold text-text">Payment method</h2>
          <fieldset class="mt-4">
            <legend class="sr-only">Choose how to pay</legend>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label
                class="flex min-h-[64px] cursor-pointer items-start gap-3 rounded-[6px] border p-4"
                :class="paymentMethod === 'card' ? 'border-primary bg-surface' : 'border-line bg-bg hover:bg-surface'"
              >
                <input
                  v-model="paymentMethod"
                  type="radio"
                  name="payment_method"
                  value="card"
                  class="mt-1 h-4 w-4 shrink-0 accent-primary"
                />
                <span>
                  <span class="flex items-center gap-2 font-semibold text-text">
                    <CreditCard :size="20" aria-hidden="true" class="text-muted" />
                    Card
                  </span>
                  <span class="mt-1 block text-[14px] text-muted">Visa and Mastercard</span>
                </span>
              </label>
              <label
                class="flex min-h-[64px] cursor-pointer items-start gap-3 rounded-[6px] border p-4"
                :class="paymentMethod === 'mobile_money' ? 'border-primary bg-surface' : 'border-line bg-bg hover:bg-surface'"
              >
                <input
                  v-model="paymentMethod"
                  type="radio"
                  name="payment_method"
                  value="mobile_money"
                  class="mt-1 h-4 w-4 shrink-0 accent-primary"
                />
                <span>
                  <span class="flex items-center gap-2 font-semibold text-text">
                    <Smartphone :size="20" aria-hidden="true" class="text-muted" />
                    Mobile money
                  </span>
                  <span class="mt-1 block text-[14px] text-muted">Approve the prompt on your phone</span>
                </span>
              </label>
            </div>
          </fieldset>
          <p class="mt-3 max-w-[60ch] text-muted">
            You enter your payment details on Paystack's secure page. We do not see your card number or mobile
            money PIN.
          </p>
        </section>

        <section
          v-if="order && order.mode === 'test' && !course.owned"
          class="surface-panel mt-6 p-5"
          aria-labelledby="test-heading"
        >
          <h2 id="test-heading" class="font-display text-[18px] font-semibold text-text">Test payment</h2>
          <p v-if="isMockApi" class="mt-1 max-w-[60ch] text-muted">
            This is a demo payment, so no money moves. Confirm below to simulate a confirmed payment and unlock the
            course.
          </p>
          <p v-else class="mt-1 max-w-[60ch] text-muted">
            No Paystack key is set, so no money moves. Confirm below to mark this order as paid and unlock the
            course.
          </p>
          <button type="button" class="btn btn-primary mt-4" :disabled="confirming" @click="confirmTest">
            {{ confirming ? 'Confirming…' : 'Confirm test payment' }}
          </button>
          <p class="mt-2 text-[14px] text-muted">Order reference: {{ order.reference }}</p>
        </section>
      </div>

      <aside aria-labelledby="summary-heading">
        <div class="rounded-[10px] border border-line bg-bg p-6">
          <h2 id="summary-heading" class="font-display text-[22px] font-semibold text-text">Order summary</h2>

          <template v-if="course.owned">
            <p class="mt-4 flex items-center gap-2 font-semibold text-text">
              <Check :size="18" aria-hidden="true" class="text-primary" />
              You already own this course
            </p>
            <RouterLink
              :to="{ name: 'lesson', params: { slug: course.slug } }"
              class="btn btn-primary mt-4 w-full"
            >
              Continue learning
            </RouterLink>
          </template>

          <template v-else>
            <dl class="mt-4 space-y-2">
              <div class="flex justify-between gap-4">
                <dt class="text-muted">Course</dt>
                <dd class="text-text">{{ price }}</dd>
              </div>
              <div class="flex justify-between gap-4">
                <dt class="text-muted">Payment method</dt>
                <dd class="text-text">{{ paymentMethod === 'card' ? 'Card' : 'Mobile money' }}</dd>
              </div>
              <div class="flex justify-between gap-4 border-t border-line pt-3 text-[18px] font-semibold text-text">
                <dt>Total</dt>
                <dd>{{ price }}</dd>
              </div>
            </dl>
            <p class="mt-2 text-[14px] text-muted">No other fees.</p>

            <button type="button" class="btn btn-primary mt-5 w-full" :disabled="paying" @click="pay">
              {{ paying ? 'Starting payment…' : `Pay ${price}` }}
            </button>
            <p v-if="payError" role="alert" class="mt-3 text-[14px] text-danger">{{ payError }}</p>
            <p v-if="!order" class="mt-3 text-[14px] text-muted">
              {{
                paymentMethod === 'mobile_money'
                  ? 'Paystack will send a prompt to your phone. Access opens once payment is confirmed.'
                  : "You will pay in Ghana cedis on Paystack's secure page."
              }}
            </p>
          </template>
        </div>
      </aside>
    </div>
  </div>
</template>
