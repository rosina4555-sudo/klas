<script setup>
import { formatPrice, lessonMeta } from '../lib/format'

defineProps({
  course: { type: Object, required: true },
})
</script>

<template>
  <article>
    <RouterLink
      :to="{ name: 'course', params: { slug: course.slug } }"
      class="block rounded-[10px] focus-visible:outline-offset-4"
    >
      <img
        :src="course.cover_path"
        :alt="`Cover of ${course.title}`"
        width="1200"
        height="675"
        loading="lazy"
        class="aspect-video w-full rounded-[10px] border border-line object-cover"
      />
      <div class="mt-4">
        <h3 class="font-display text-[22px] font-semibold leading-[1.15] text-text">{{ course.title }}</h3>
        <p class="mt-1 text-muted">{{ course.instructor_name }}</p>
        <div class="mt-2 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
          <p class="text-[14px] text-muted">{{ lessonMeta(course.lesson_count, course.total_duration_seconds) }}</p>
          <p class="text-[16px] font-semibold text-text">{{ formatPrice(course.price_pesewas, course.currency) }}</p>
        </div>
      </div>
    </RouterLink>
  </article>
</template>
