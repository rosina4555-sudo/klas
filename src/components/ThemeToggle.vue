<script setup>
import { Sun, Moon } from 'lucide-vue-next'
import { useTheme } from '../stores/theme'

const { state, toggle } = useTheme()
</script>

<template>
  <button
    type="button"
    class="btn btn-secondary w-11 px-0"
    :aria-label="state.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
    @click="toggle"
  >
    <Sun v-if="state.theme === 'dark'" :size="18" aria-hidden="true" />
    <Moon v-else :size="18" aria-hidden="true" />
  </button>
</template>
