<script setup>
import { computed } from 'vue'
import { BookOpen, CircleAlert } from 'lucide-vue-next'

const props = defineProps({
  tone: { type: String, default: 'empty' },
  title: { type: String, required: true },
  message: { type: String, default: '' },
})

const icon = computed(() => (props.tone === 'error' ? CircleAlert : BookOpen))
</script>

<template>
  <div
    class="mx-auto flex max-w-[52ch] flex-col items-center gap-2 py-16 text-center"
    :role="tone === 'error' ? 'alert' : 'status'"
  >
    <component
      :is="icon"
      :size="28"
      aria-hidden="true"
      :class="tone === 'error' ? 'text-danger' : 'text-muted'"
    />
    <h2 class="font-display text-[22px] font-semibold text-text">{{ title }}</h2>
    <p v-if="message" class="text-muted">{{ message }}</p>
    <div v-if="$slots.default" class="mt-4 flex flex-wrap justify-center gap-3">
      <slot />
    </div>
  </div>
</template>
