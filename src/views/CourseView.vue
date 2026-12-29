<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, Check, ChevronDown, Lock, Play } from 'lucide-vue-next'
import StatusMessage from '../components/StatusMessage.vue'
import { api } from '../lib/api'
import { formatDuration, formatPrice, lessonMeta } from '../lib/format'
import { useAuth } from '../stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuth()

const course = ref(null)
const loading = ref(true)
const error = ref('')
const notFound = ref(false)

async function load() {
  loading.value = true
  error.value = ''
  notFound.value = false
  try {
    const data = await api(`/api/courses/${encodeURIComponent(route.params.slug)}`)
    course.value = data.course
  } catch (e) {
    if (e.status === 404) notFound.value = true
    else error.value = e.message
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  await auth.init()
  load()
})

// The owned flag depends on who is signed in.
watch(
  () => auth.state.user?.id,
  () => {
    if (course.value) load()
  }
)

watch(
  () => route.params.slug,
  () => load()
)

const price = computed(() => (course.value ? formatPrice(course.value.price_pesewas, course.value.currency) : ''))
const buyLabel = computed(() => `Buy for ${price.value}`)
const previewCount = computed(() => {
  if (!course.value) return 0
  return course.value.curriculum.reduce(
    (sum, module) => sum + module.lessons.filter((lesson) => lesson.is_preview).length,
    0
  )
})
const previewLabel = computed(() =>
  previewCount.value === 1 ? 'One free preview lesson' : `${previewCount.value} free preview lessons`
)

function canPlay(lesson) {
  return course.value.owned || lesson.is_preview
}

function startCheckout() {
  router.push({ name: 'checkout', params: { slug: route.params.slug } })
}
</script>

<template>
  <div class="page-container pb-28 pt-6 lg:pb-12 lg:pt-8">
    <RouterLink :to="{ name: 'home' }" class="inline-flex min-h-[44px] items-center gap-1.5 text-[14px] font-semibold text-muted hover:text-primary">
      <ArrowLeft :size="16" aria-hidden="true" />
      All courses
    </RouterLink>

    <!-- Loading skeleton matching the layout -->
    <div v-if="loading" class="mt-4 grid grid-cols-1 gap-12 lg:grid-cols-[minmax(0,1fr)_340px]" aria-hidden="true">
      <div>
        <div class="skeleton h-10 w-4/5"></div>
        <div class="skeleton mt-4 h-5 w-2/3"></div>
        <div class="skeleton mt-3 h-4 w-1/3"></div>
        <div class="skeleton mt-8 aspect-video w-full rounded-[10px]"></div>
        <div class="skeleton mt-8 h-6 w-1/3"></div>
        <div class="skeleton mt-4 h-4 w-full"></div>
        <div class="skeleton mt-2 h-4 w-5/6"></div>
      </div>
      <div class="hidden lg:block">
        <div class="skeleton h-72 w-full rounded-[10px]"></div>
      </div>
      <span class="sr-only">Loading course</span>
    </div>

    <StatusMessage v-else-if="notFound" title="This course does not exist." message="It may have been removed.">
      <RouterLink :to="{ name: 'home' }" class="btn btn-primary">Browse courses</RouterLink>
    </StatusMessage>

    <StatusMessage v-else-if="error" tone="error" title="Could not load this course." :message="error">
      <button type="button" class="btn btn-primary" @click="load">Try again</button>
    </StatusMessage>

    <div v-else-if="course" class="mt-4 grid grid-cols-1 gap-12 lg:grid-cols-[minmax(0,1fr)_340px]">
      <div class="min-w-0">
        <p class="text-[14px] font-semibold text-muted">{{ course.category }}</p>
        <h1 class="mt-2 max-w-[22ch] font-display text-[36px] font-semibold leading-[1.15] text-text sm:text-[48px]">
          {{ course.title }}
        </h1>
        <p class="mt-4 max-w-[60ch] text-[18px] text-muted">{{ course.subtitle }}</p>
        <p class="mt-5 text-text">
          Taught by <span class="font-semibold">{{ course.instructor_name }}</span>
        </p>
        <p class="text-[14px] text-muted">
          {{ lessonMeta(course.lesson_count, course.total_duration_seconds) }}
        </p>

        <img
          :src="course.cover_path"
          :alt="`Cover of ${course.title}`"
          width="1200"
          height="675"
          class="mt-8 aspect-video w-full rounded-[10px] border border-line object-cover"
        />

        <section class="mt-10" aria-labelledby="outcomes-heading">
          <h2 id="outcomes-heading" class="font-display text-[28px] font-semibold text-text">What you will learn</h2>
          <ul class="mt-4 space-y-3">
            <li v-for="item in course.outcomes" :key="item" class="flex gap-3">
              <Check :size="20" aria-hidden="true" class="mt-0.5 shrink-0 text-primary" />
              <span class="max-w-[62ch]">{{ item }}</span>
            </li>
          </ul>
        </section>

        <section class="mt-10" aria-labelledby="curriculum-heading">
          <h2 id="curriculum-heading" class="font-display text-[28px] font-semibold text-text">Curriculum</h2>
          <p class="mt-1 text-[14px] text-muted">
            {{ lessonMeta(course.lesson_count, course.total_duration_seconds) }}.
          </p>

          <div class="mt-4">
            <details v-for="(module, index) in course.curriculum" :key="module.id" open class="group border-t border-line">
              <summary
                class="flex min-h-[56px] cursor-pointer list-none items-center justify-between gap-4 py-3 [&::-webkit-details-marker]:hidden"
              >
                <span>
                  <span class="block text-[14px] font-semibold text-muted">Module {{ index + 1 }}</span>
                  <span class="font-display text-[18px] font-semibold text-text">{{ module.title }}</span>
                </span>
                <ChevronDown
                  :size="20"
                  aria-hidden="true"
                  class="shrink-0 text-muted transition-transform duration-150 ease-out group-open:rotate-180"
                />
              </summary>
              <ul class="pb-3">
                <li v-for="lesson in module.lessons" :key="lesson.id">
                  <RouterLink
                    v-if="canPlay(lesson)"
                    :to="{ name: 'lesson', params: { slug: course.slug, lessonId: lesson.id } }"
                    class="-mx-2 flex min-h-[44px] items-center gap-3 rounded-[6px] px-2 py-2 hover:bg-surface"
                  >
                    <Play :size="16" aria-hidden="true" class="shrink-0 text-primary" />
                    <span class="min-w-0 flex-1 text-text">{{ lesson.title }}</span>
                    <span
                      v-if="lesson.is_preview && !course.owned"
                      class="shrink-0 text-[14px] font-semibold text-primary"
                    >
                      Free preview
                    </span>
                    <span v-else-if="course.owned" class="shrink-0 text-[14px] font-semibold text-primary">Watch</span>
                    <span class="shrink-0 text-[14px] text-muted">{{ formatDuration(lesson.duration_seconds) }}</span>
                  </RouterLink>
                  <div v-else class="-mx-2 flex min-h-[44px] items-center gap-3 px-2 py-2">
                    <Lock :size="16" aria-hidden="true" class="shrink-0 text-muted" />
                    <span class="min-w-0 flex-1 text-text">{{ lesson.title }}</span>
                    <span class="shrink-0 text-[14px] text-muted">{{ formatDuration(lesson.duration_seconds) }}</span>
                    <span class="sr-only">Included after you buy</span>
                  </div>
                </li>
              </ul>
            </details>
            <div class="border-t border-line"></div>
          </div>
        </section>

        <section v-if="course.description" class="mt-10" aria-labelledby="about-heading">
          <h2 id="about-heading" class="font-display text-[28px] font-semibold text-text">About this course</h2>
          <p class="mt-3 max-w-[65ch] text-text">{{ course.description }}</p>
        </section>

        <section class="mt-10" aria-labelledby="instructor-heading">
          <h2 id="instructor-heading" class="font-display text-[28px] font-semibold text-text">Instructor</h2>
          <p class="mt-3 font-display text-[18px] font-semibold text-text">{{ course.instructor_name }}</p>
          <p class="mt-1 max-w-[65ch] text-muted">{{ course.instructor_bio }}</p>
        </section>

        <section v-if="course.requirements.length" class="mt-10" aria-labelledby="requirements-heading">
          <h2 id="requirements-heading" class="font-display text-[28px] font-semibold text-text">Requirements</h2>
          <ul class="mt-3 list-disc space-y-1.5 pl-5">
            <li v-for="item in course.requirements" :key="item" class="max-w-[62ch]">{{ item }}</li>
          </ul>
        </section>
      </div>

      <!-- Purchase panel, desktop -->
      <aside class="hidden self-start lg:sticky lg:top-6 lg:block" aria-label="Buy this course">
        <div class="rounded-[10px] border border-line bg-bg p-6">
          <p class="font-display text-[36px] font-semibold leading-none text-text">{{ price }}</p>
          <p class="mt-2 text-[14px] text-muted">One-time payment in Ghana cedis.</p>

          <template v-if="course.owned">
            <p class="mt-5 flex items-center gap-2 font-semibold text-text">
              <Check :size="18" aria-hidden="true" class="text-primary" />
              You own this course
            </p>
            <RouterLink
              :to="{ name: 'lesson', params: { slug: course.slug } }"
              class="btn btn-primary mt-4 w-full"
            >
              Continue learning
            </RouterLink>
          </template>
          <button v-else type="button" class="btn btn-primary mt-5 w-full" @click="startCheckout">
            {{ buyLabel }}
          </button>

          <ul class="mt-6 space-y-2.5 border-t border-line pt-5">
            <li class="flex gap-2.5">
              <Check :size="18" aria-hidden="true" class="mt-0.5 shrink-0 text-primary" />
              <span>{{ lessonMeta(course.lesson_count, course.total_duration_seconds) }}</span>
            </li>
            <li class="flex gap-2.5">
              <Check :size="18" aria-hidden="true" class="mt-0.5 shrink-0 text-primary" />
              <span>Watch on your phone or computer</span>
            </li>
            <li class="flex gap-2.5">
              <Check :size="18" aria-hidden="true" class="mt-0.5 shrink-0 text-primary" />
              <span>Keep access to every lesson after you buy</span>
            </li>
            <li v-if="previewCount > 0 && !course.owned" class="flex gap-2.5">
              <Check :size="18" aria-hidden="true" class="mt-0.5 shrink-0 text-primary" />
              <span>{{ previewLabel }}</span>
            </li>
          </ul>
        </div>
      </aside>
    </div>

    <!-- Purchase panel, mobile bottom bar -->
    <div
      v-if="course && !loading"
      class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-bg p-3 lg:hidden"
      aria-label="Buy this course"
    >
      <div class="mx-auto flex max-w-[1200px] items-center justify-between gap-4">
        <div>
          <p class="font-display text-[22px] font-semibold leading-none text-text">{{ price }}</p>
          <p class="mt-1 text-[14px] text-muted">
            {{ course.owned ? 'You own this course' : 'One-time payment' }}
          </p>
        </div>
        <RouterLink
          v-if="course.owned"
          :to="{ name: 'lesson', params: { slug: course.slug } }"
          class="btn btn-primary"
        >
          Continue learning
        </RouterLink>
        <button v-else type="button" class="btn btn-primary" @click="startCheckout">{{ buyLabel }}</button>
      </div>
    </div>
  </div>
</template>
