<script setup>
import { Lock, Play } from 'lucide-vue-next'
import ProgressBar from './ProgressBar.vue'
import { progressText } from '../lib/format'

const props = defineProps({
  courseSlug: { type: String, required: true },
  curriculum: { type: Array, default: () => [] },
  currentId: { type: Number, default: null },
  completedLessons: { type: Number, default: 0 },
  totalLessons: { type: Number, default: 0 },
  enrolled: { type: Boolean, default: false },
})

function playable(lesson) {
  return props.enrolled || lesson.is_preview
}

function percent() {
  if (!props.totalLessons) return 0
  return (props.completedLessons / props.totalLessons) * 100
}
</script>

<template>
  <div class="rounded-[10px] border border-line bg-bg p-4">
    <div class="flex items-baseline justify-between gap-3">
      <h2 class="font-display text-[18px] font-semibold text-text">Lessons</h2>
      <p class="text-[14px] text-muted">{{ progressText(completedLessons, totalLessons) }}</p>
    </div>
    <ProgressBar class="mt-3" :value="percent()" label="Lessons completed" />

    <ol class="mt-4 space-y-4" aria-label="Curriculum">
      <li v-for="(module, mIndex) in curriculum" :key="module.id">
        <p class="text-[14px] font-semibold text-muted">Module {{ mIndex + 1 }}</p>
        <p class="font-display text-[16px] font-semibold text-text">{{ module.title }}</p>
        <ol class="mt-1">
          <li v-for="lesson in module.lessons" :key="lesson.id">
            <RouterLink
              v-if="playable(lesson)"
              :to="{ name: 'lesson', params: { slug: courseSlug, lessonId: lesson.id } }"
              :aria-current="lesson.id === currentId ? 'page' : undefined"
              class="flex min-h-[44px] items-center gap-2 rounded-[6px] border-l-2 py-2 pl-[6px] pr-2 text-[16px] text-text hover:bg-surface"
              :class="lesson.id === currentId ? 'border-primary bg-surface font-semibold' : 'border-transparent'"
            >
              <Play
                v-if="lesson.id === currentId"
                :size="14"
                aria-hidden="true"
                class="shrink-0 text-primary"
              />
              <span v-else class="w-[14px] shrink-0" aria-hidden="true"></span>
              <span class="min-w-0 flex-1">{{ lesson.title }}</span>
              <span v-if="lesson.completed" class="shrink-0 text-[14px] font-semibold text-primary">Done</span>
            </RouterLink>
            <div
              v-else
              class="flex min-h-[44px] items-center gap-2 px-0 py-2 text-[16px] text-muted"
            >
              <Lock :size="14" aria-hidden="true" class="shrink-0" />
              <span class="min-w-0 flex-1">{{ lesson.title }}</span>
              <span class="sr-only">Locked until you buy the course</span>
            </div>
          </li>
        </ol>
      </li>
    </ol>
  </div>
</template>
