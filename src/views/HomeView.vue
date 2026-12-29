<script setup>
import { computed, onMounted, ref } from 'vue'
import { Search } from 'lucide-vue-next'
import CourseCard from '../components/CourseCard.vue'
import StatusMessage from '../components/StatusMessage.vue'
import { api } from '../lib/api'

const courses = ref([])
const categories = ref([])
const loading = ref(true)
const error = ref('')
const query = ref('')
const category = ref('All')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const data = await api('/api/courses', { auth: false })
    courses.value = data.courses
    categories.value = data.categories
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}

onMounted(load)

const filtered = computed(() => {
  const q = query.value.trim().toLowerCase()
  return courses.value.filter((course) => {
    const matchCategory = category.value === 'All' || course.category === category.value
    const matchQuery =
      q === '' || `${course.title} ${course.subtitle} ${course.instructor_name}`.toLowerCase().includes(q)
    return matchCategory && matchQuery
  })
})

const hasFilters = computed(() => query.value.trim() !== '' || category.value !== 'All')

function clearFilters() {
  query.value = ''
  category.value = 'All'
}
</script>

<template>
  <div>
    <section class="page-container pt-10 sm:pt-14">
      <h1 class="font-display text-[36px] font-semibold leading-[1.15] text-text sm:text-[48px]">Courses</h1>
      <p class="mt-3 max-w-[56ch] text-[18px] text-muted">
        Buy a course once and learn at your own pace, on your phone or computer.
      </p>

      <div class="mt-8 flex flex-col gap-4">
        <div class="relative max-w-[420px]">
          <label for="course-search" class="sr-only">Search courses</label>
          <Search
            :size="18"
            aria-hidden="true"
            class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"
          />
          <input
            id="course-search"
            v-model="query"
            type="search"
            class="field-input pl-10"
            placeholder="Search by title or instructor"
            autocomplete="off"
          />
        </div>

        <div v-if="categories.length" class="flex flex-wrap gap-2" role="group" aria-label="Filter by category">
          <button type="button" class="chip" :aria-pressed="category === 'All'" @click="category = 'All'">
            All
          </button>
          <button
            v-for="item in categories"
            :key="item"
            type="button"
            class="chip"
            :aria-pressed="category === item"
            @click="category = item"
          >
            {{ item }}
          </button>
        </div>
      </div>
    </section>

    <section class="page-container pb-8 pt-8" aria-label="Course list" aria-live="polite">
      <div v-if="loading" class="grid grid-cols-1 gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
        <div v-for="n in 3" :key="n" aria-hidden="true">
          <div class="skeleton aspect-video w-full rounded-[10px]"></div>
          <div class="skeleton mt-4 h-5 w-3/4"></div>
          <div class="skeleton mt-2 h-4 w-1/3"></div>
          <div class="skeleton mt-3 h-4 w-1/2"></div>
        </div>
        <span class="sr-only">Loading courses</span>
      </div>

      <StatusMessage v-else-if="error" tone="error" title="Could not load courses." :message="error">
        <button type="button" class="btn btn-primary" @click="load">Try again</button>
      </StatusMessage>

      <StatusMessage
        v-else-if="filtered.length === 0 && hasFilters"
        title="No course matches your search."
        message="Try a different word or clear the filters."
      >
        <button type="button" class="btn btn-secondary" @click="clearFilters">Clear filters</button>
      </StatusMessage>

      <StatusMessage
        v-else-if="filtered.length === 0"
        title="No courses are on sale yet."
        message="Come back soon."
      />

      <div v-else class="grid grid-cols-1 gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
        <CourseCard v-for="course in filtered" :key="course.id" :course="course" />
      </div>
    </section>
  </div>
</template>
