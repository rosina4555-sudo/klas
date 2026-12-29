<script setup>
import { onMounted, ref } from 'vue'
import { ArrowRight } from 'lucide-vue-next'
import ProgressBar from '../components/ProgressBar.vue'
import StatusMessage from '../components/StatusMessage.vue'
import { api } from '../lib/api'
import { progressText } from '../lib/format'

const courses = ref([])
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const data = await api('/api/me/learning')
    courses.value = data.courses
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}

onMounted(load)

function percent(item) {
  if (!item.total_lessons) return 0
  return (item.completed_lessons / item.total_lessons) * 100
}
</script>

<template>
  <div class="page-container py-10 sm:py-14">
    <h1 class="font-display text-[36px] font-semibold leading-[1.15] text-text sm:text-[48px]">My learning</h1>
    <p class="mt-3 max-w-[56ch] text-[18px] text-muted">Pick up where you left off. Your progress is saved.</p>

    <div v-if="loading" class="mt-10 space-y-6" aria-hidden="true">
      <div class="skeleton h-52 w-full rounded-[10px]"></div>
      <div class="skeleton h-20 w-full"></div>
      <span class="sr-only">Loading your courses</span>
    </div>

    <StatusMessage v-else-if="error" tone="error" title="Could not load your courses." :message="error">
      <button type="button" class="btn btn-primary" @click="load">Try again</button>
    </StatusMessage>

    <StatusMessage
      v-else-if="courses.length === 0"
      title="You have no courses yet."
      message="Browse courses to find one to buy."
    >
      <RouterLink :to="{ name: 'home' }" class="btn btn-primary">Browse courses</RouterLink>
    </StatusMessage>

    <div v-else class="mt-10">
      <!-- The last lesson comes first with a Continue button. -->
      <section
        v-for="(item, index) in courses.slice(0, 1)"
        :key="item.course.id"
        aria-labelledby="continue-heading"
      >
        <p id="continue-heading" class="flex items-center gap-2 text-[14px] font-semibold text-text">
          <span class="inline-block h-3 w-3 rounded-[2px] bg-accent" aria-hidden="true"></span>
          Continue learning
        </p>
        <div class="mt-3 grid grid-cols-1 gap-6 rounded-[10px] border border-line bg-bg p-4 sm:grid-cols-[220px_minmax(0,1fr)] sm:p-6">
          <img
            :src="item.course.cover_path"
            :alt="`Cover of ${item.course.title}`"
            width="1200"
            height="675"
            class="aspect-video w-full rounded-[10px] border border-line object-cover"
          />
          <div class="flex min-w-0 flex-col items-start">
            <h2 class="font-display text-[22px] font-semibold leading-[1.15] text-text">{{ item.course.title }}</h2>
            <p v-if="item.continue_lesson" class="mt-2 text-muted">
              {{ item.completed_lessons < item.total_lessons ? 'Next up:' : 'Last lesson:' }}
              <span class="font-semibold text-text">{{ item.continue_lesson.title }}</span>
            </p>
            <p class="mt-3 text-[14px] text-muted">{{ progressText(item.completed_lessons, item.total_lessons) }}</p>
            <ProgressBar class="mt-2 max-w-[420px]" :value="percent(item)" :label="`Progress in ${item.course.title}`" />
            <RouterLink
              v-if="item.continue_lesson"
              :to="{ name: 'lesson', params: { slug: item.course.slug, lessonId: item.continue_lesson.id } }"
              class="btn btn-primary mt-5"
            >
              Continue
              <ArrowRight :size="18" aria-hidden="true" />
            </RouterLink>
          </div>
        </div>
      </section>

      <!-- Other courses, with progress shown as "7 of 20 lessons". -->
      <section v-if="courses.length > 1" class="mt-12" aria-labelledby="other-heading">
        <h2 id="other-heading" class="font-display text-[22px] font-semibold text-text">Your other courses</h2>
        <ul class="mt-4 divide-y divide-line border-y border-line">
          <li v-for="item in courses.slice(1)" :key="item.course.id">
            <RouterLink
              :to="{ name: 'lesson', params: { slug: item.course.slug } }"
              class="-mx-2 flex min-h-[44px] flex-col gap-3 px-2 py-4 hover:bg-surface sm:flex-row sm:items-center"
            >
              <img
                :src="item.course.cover_path"
                :alt="`Cover of ${item.course.title}`"
                width="1200"
                height="675"
                class="aspect-video w-full rounded-[10px] border border-line object-cover sm:w-40 sm:shrink-0"
              />
              <div class="min-w-0 flex-1">
                <p class="font-display text-[18px] font-semibold text-text">{{ item.course.title }}</p>
                <p class="mt-1 text-[14px] text-muted">
                  {{ progressText(item.completed_lessons, item.total_lessons) }}
                </p>
                <ProgressBar class="mt-2 max-w-[420px]" :value="percent(item)" :label="`Progress in ${item.course.title}`" />
              </div>
              <ArrowRight :size="18" aria-hidden="true" class="hidden shrink-0 text-muted sm:block" />
            </RouterLink>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>
