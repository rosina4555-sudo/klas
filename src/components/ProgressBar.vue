<script setup>
defineProps({
  value: { type: Number, default: 0 },
  label: { type: String, default: 'Course progress' },
})
</script>

<template>
  <div
    class="h-2 w-full overflow-hidden rounded-full bg-line"
    role="progressbar"
    aria-valuemin="0"
    aria-valuemax="100"
    :aria-valuenow="Math.round(value)"
    :aria-label="label"
  >
    <div class="h-full rounded-full bg-primary" :style="{ width: `${Math.min(100, Math.max(0, value))}%` }" />
  </div>
</template>
