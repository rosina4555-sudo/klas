import { reactive } from 'vue'

const THEME_KEY = 'klas_theme'

function prefersDark() {
  return typeof window !== 'undefined' && window.matchMedia('(prefers-color-scheme: dark)').matches
}

function initialTheme() {
  try {
    const saved = localStorage.getItem(THEME_KEY)
    if (saved === 'light' || saved === 'dark') return saved
  } catch {
    // Ignore blocked storage.
  }
  return prefersDark() ? 'dark' : 'light'
}

const state = reactive({ theme: initialTheme() })

function apply() {
  document.documentElement.classList.toggle('dark', state.theme === 'dark')
}

function toggle() {
  state.theme = state.theme === 'dark' ? 'light' : 'dark'
  try {
    localStorage.setItem(THEME_KEY, state.theme)
  } catch {
    // Ignore blocked storage.
  }
  apply()
}

export function initTheme() {
  apply()
}

export function useTheme() {
  return { state, toggle }
}
