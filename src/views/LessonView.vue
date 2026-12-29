<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, ArrowRight, Check, ChevronDown, Download, Play } from 'lucide-vue-next'
import LessonSidebar from '../components/LessonSidebar.vue'
import StatusMessage from '../components/StatusMessage.vue'
import { api } from '../lib/api'
import { formatDuration, formatPrice } from '../lib/format'
import { useAuth } from '../stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuth()

const slug = computed(() => String(route.params.slug || ''))
const lessonId = computed(() => (route.params.lessonId ? Number(route.params.lessonId) : null))

const data = ref(null)
const curriculum = ref([])
const completedCount = ref(0)
const totalLessons = ref(0)
const previewLessonId = ref(null)
const loading = ref(true)
const error = ref(null)
const sidebarOpen = ref(false)
const videoEl = ref(null)
const videoError = ref('')
const videoReloadKey = ref(0)
const videoReloading = ref(false)
const downloadingId = ref(null)
const downloadError = ref('')

let lastSavedAt = -1
let loadSeq = 0
let resumeTimeAfterReload = null

const courseSlug = computed(() => data.value?.course.slug || slug.value)

const sidebarProps = computed(() => ({
  courseSlug: courseSlug.value,
  curriculum: curriculum.value,
  currentId: data.value?.lesson.id ?? null,
  completedLessons: completedCount.value,
  totalLessons: totalLessons.value,
  enrolled: data.value?.enrolled ?? false,
}))

const price = computed(() => (data.value ? formatPrice(data.value.course.price_pesewas, data.value.course.currency) : ''))

async function load() {
  const seq = ++loadSeq
  loading.value = true
  error.value = null
  videoError.value = ''
  downloadError.value = ''
  data.value = null
  lastSavedAt = -1
  try {
    if (lessonId.value === null) {
      let targetId = null
      if (auth.isLoggedIn.value) {
        try {
          const overview = await api(`/api/me/courses/${encodeURIComponent(slug.value)}`)
          if (overview.continue_lesson) targetId = overview.continue_lesson.id
        } catch (e) {
          if (e.status !== 401 && e.status !== 403) throw e
        }
      }
      if (targetId === null) {
        const { course } = await api(`/api/courses/${encodeURIComponent(slug.value)}`, { auth: false })
        previewLessonId.value = course.preview_lesson_id
        if (!course.preview_lesson_id) {
          throw { status: 403, code: 'no_preview', message: '' }
        }
        targetId = course.preview_lesson_id
      }
      if (seq === loadSeq) {
        await router.replace({ name: 'lesson', params: { slug: slug.value, lessonId: targetId } })
      }
      return
    }

    const lesson = await api(`/api/lessons/${lessonId.value}`)
    if (seq !== loadSeq) return
    data.value = lesson

    if (lesson.enrolled) {
      const overview = await api(`/api/me/courses/${encodeURIComponent(lesson.course.slug)}`)
      if (seq !== loadSeq) return
      curriculum.value = overview.curriculum
      completedCount.value = overview.completed_lessons
      totalLessons.value = overview.total_lessons
    } else {
      const { course } = await api(`/api/courses/${encodeURIComponent(lesson.course.slug)}`, { auth: false })
      if (seq !== loadSeq) return
      curriculum.value = course.curriculum
      previewLessonId.value = course.preview_lesson_id
      completedCount.value = 0
      totalLessons.value = course.lesson_count
    }
  } catch (e) {
    if (seq !== loadSeq) return
    error.value = { status: e.status || 0, code: e.code || '', message: e.message }
    if ((e.status === 401 || e.status === 403) && previewLessonId.value === null) {
      try {
        const { course } = await api(`/api/courses/${encodeURIComponent(slug.value)}`, { auth: false })
        if (seq === loadSeq) previewLessonId.value = course.preview_lesson_id
      } catch {
        // Course might not exist; the error message above covers that case.
      }
    }
  } finally {
    if (seq === loadSeq) {
      loading.value = false
      await nextTick()
    }
  }
}

onMounted(async () => {
  await auth.init()
  window.addEventListener('pagehide', saveOnLeave)
  load()
})

watch(
  () => [slug.value, lessonId.value],
  ([newSlug, newLessonId], [oldSlug, oldLessonId] = []) => {
    if (newSlug === oldSlug && newLessonId === oldLessonId) return
    saveOnLeave()
    sidebarOpen.value = false
    if (data.value?.lesson.id === newLessonId && data.value?.course.slug === newSlug) return
    load()
  }
)

/* ---------- playback position memory ---------- */

function onLoadedMetadata(event) {
  const video = event.target
  const isReload = resumeTimeAfterReload !== null
  const saved = isReload ? resumeTimeAfterReload : Number(data.value?.progress?.position_seconds || 0)
  resumeTimeAfterReload = null
  const duration = video.duration
  const nearEnd = Number.isFinite(duration) && saved >= duration - 5
  if (!isReload && data.value?.progress?.completed) return
  if (saved > 0 && !nearEnd) {
    try {
      video.currentTime = saved
    } catch {
      // The browser refused the seek. Start from the beginning.
    }
  }
}

function onTimeUpdate(event) {
  if (!data.value?.enrolled) return
  const current = Math.floor(event.target.currentTime)
  if (current - lastSavedAt >= 8) {
    lastSavedAt = current
    saveProgress(current)
  }
}

function onPause(event) {
  if (!data.value?.enrolled) return
  saveProgress(Math.floor(event.target.currentTime))
}

function onEnded(event) {
  if (!data.value?.enrolled) return
  const duration = Math.floor(event.target.duration || data.value.lesson.duration_seconds || 0)
  saveProgress(duration, true)
  markCompleteLocally()
}

function onVideoError() {
  videoError.value = 'The video could not load. Your internet connection or the video link may have expired.'
}

async function refreshVideo() {
  if (!data.value?.lesson?.id || videoReloading.value) return
  videoReloading.value = true
  videoError.value = ''
  const currentTime = videoEl.value && Number.isFinite(videoEl.value.currentTime) ? videoEl.value.currentTime : null
  try {
    const media = await api(`/api/lessons/${data.value.lesson.id}/media`, { method: 'POST' })
    if (data.value?.lesson) {
      data.value.lesson.video_url = media.video_url
      data.value.captions = media.captions || []
      if (data.value.enrolled) data.value.files = media.files || []
    }
    resumeTimeAfterReload = currentTime
    videoReloadKey.value += 1
  } catch (e) {
    videoError.value = e.message || 'Could not get a fresh video link. Try again.'
  } finally {
    videoReloading.value = false
  }
}

async function saveProgress(position, completed) {
  if (!data.value?.lesson) return
  const payload = { position_seconds: Math.max(0, Math.floor(position)) }
  if (completed !== undefined) payload.completed = completed
  try {
    await api(`/api/progress/${data.value.lesson.id}`, {
      method: 'PUT',
      body: payload,
      keepalive: true,
    })
  } catch {
    // Keep playing. The next time update saves again.
  }
}

function markCompleteLocally() {
  if (!data.value) return
  data.value.progress.completed = true
  for (const module of curriculum.value) {
    for (const lesson of module.lessons) {
      if (lesson.id === data.value.lesson.id && !lesson.completed) {
        lesson.completed = true
        completedCount.value += 1
      }
    }
  }
}

function saveOnLeave() {
  const video = videoEl.value
  if (!video || !data.value?.enrolled || !Number.isFinite(video.currentTime)) return
  if (video.currentTime > 0) saveProgress(video.currentTime)
}

async function downloadFile(file) {
  if (downloadingId.value) return
  downloadingId.value = file.id
  downloadError.value = ''
  try {
    let response = await fetch(file.url)
    if (response.status === 401 || response.status === 403) {
      const media = await api(`/api/lessons/${data.value.lesson.id}/media`, { method: 'POST' })
      const fresh = (media.files || []).find((item) => item.id === file.id)
      if (fresh) file.url = fresh.url
      response = await fetch(file.url)
    }
    if (!response.ok) {
      throw new Error('The file could not be downloaded. Try again.')
    }
    const blob = await response.blob()
    const disposition = response.headers.get('content-disposition') || ''
    const match = /filename="?([^";]+)"?/i.exec(disposition)
    const filename = match ? match[1] : file.file_name || 'lesson-download'
    const objectUrl = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = objectUrl
    link.download = filename
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(objectUrl), 1000)
  } catch (e) {
    downloadError.value = e.message || 'Could not download the file. Try again.'
  } finally {
    downloadingId.value = null
  }
}

onBeforeUnmount(() => {
  window.removeEventListener('pagehide', saveOnLeave)
  saveOnLeave()
  loadSeq += 1
})
</script>

<template>
  <div class="page-container py-6 sm:py-8">
    <!-- Loading skeleton matching the player layout -->
    <div v-if="loading" aria-hidden="true">
      <div class="skeleton h-5 w-32"></div>
      <div class="mt-6 grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div>
          <div class="skeleton aspect-video w-full rounded-[10px]"></div>
          <div class="skeleton mt-6 h-4 w-1/4"></div>
          <div class="skeleton mt-3 h-8 w-3/5"></div>
          <div class="skeleton mt-3 h-4 w-4/5"></div>
        </div>
        <div class="hidden lg:block">
          <div class="skeleton h-96 w-full rounded-[10px]"></div>
        </div>
      </div>
      <span class="sr-only">Loading lesson</span>
    </div>

    <!-- Not allowed / sign-in needed / not found / network error -->
    <div v-else-if="error" class="py-8">
      <StatusMessage
        v-if="error.code === 'no_preview'"
        title="There is no free preview for this course."
        message="Buy the course to open its lessons. You can read what is covered on the course page."
      >
        <RouterLink :to="{ name: 'course', params: { slug } }" class="btn btn-primary">View course and price</RouterLink>
        <RouterLink
          v-if="!auth.isLoggedIn.value"
          :to="{ name: 'login', query: { next: route.fullPath } }"
          class="btn btn-secondary"
        >
          Sign in
        </RouterLink>
      </StatusMessage>

      <StatusMessage
        v-else-if="error.status === 403 || error.code === 'not_enrolled'"
        title="You do not own this course yet."
        message="Buy the course to open this lesson and save your progress."
      >
        <RouterLink
          v-if="previewLessonId && previewLessonId !== lessonId"
          :to="{ name: 'lesson', params: { slug, lessonId: previewLessonId } }"
          class="btn btn-primary"
        >
          Watch free preview
        </RouterLink>
        <RouterLink
          :to="{ name: 'course', params: { slug } }"
          class="btn btn-secondary"
        >
          View course and price
        </RouterLink>
        <RouterLink
          v-if="!auth.isLoggedIn.value"
          :to="{ name: 'login', query: { next: route.fullPath } }"
          class="btn btn-secondary"
        >
          Sign in
        </RouterLink>
      </StatusMessage>

      <StatusMessage
        v-else-if="error.status === 401 || error.code === 'unauthenticated'"
        title="Sign in to open this lesson."
        message="You need to be signed in to watch your lessons and keep your progress."
      >
        <RouterLink :to="{ name: 'login', query: { next: route.fullPath } }" class="btn btn-primary">Sign in</RouterLink>
        <RouterLink :to="{ name: 'course', params: { slug } }" class="btn btn-secondary">View course</RouterLink>
      </StatusMessage>

      <StatusMessage
        v-else-if="error.status === 404"
        title="This lesson could not be found."
        message="It may have been removed, or the course link is wrong."
      >
        <RouterLink :to="{ name: 'course', params: { slug } }" class="btn btn-primary">View course</RouterLink>
        <RouterLink v-if="auth.isLoggedIn.value" :to="{ name: 'learning' }" class="btn btn-secondary">
          Go to My learning
        </RouterLink>
      </StatusMessage>

      <StatusMessage v-else tone="error" title="Could not load this lesson." :message="error.message">
        <button type="button" class="btn btn-primary" @click="load">Try again</button>
        <RouterLink :to="{ name: 'course', params: { slug } }" class="btn btn-secondary">View course</RouterLink>
      </StatusMessage>
    </div>

    <div v-else-if="data">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <RouterLink
          :to="data.enrolled ? { name: 'learning' } : { name: 'course', params: { slug: courseSlug } }"
          class="inline-flex min-h-[44px] items-center gap-1.5 text-[14px] font-semibold text-muted hover:text-primary"
        >
          <ArrowLeft :size="16" aria-hidden="true" />
          {{ data.enrolled ? 'My learning' : 'Course page' }}
        </RouterLink>
        <p class="text-[14px] text-muted">{{ data.course.title }}</p>
      </div>

      <!-- Curriculum toggle on small screens -->
      <button
        type="button"
        class="btn btn-secondary mt-3 w-full justify-between lg:hidden"
        :aria-expanded="sidebarOpen"
        aria-controls="lesson-sidebar-mobile"
        @click="sidebarOpen = !sidebarOpen"
      >
        <span>Lessons: {{ completedCount }} of {{ totalLessons }}</span>
        <ChevronDown
          :size="18"
          aria-hidden="true"
          class="transition-transform duration-150 ease-out"
          :class="sidebarOpen ? 'rotate-180' : ''"
        />
      </button>
      <div v-show="sidebarOpen" id="lesson-sidebar-mobile" class="mt-3 lg:hidden">
        <LessonSidebar v-bind="sidebarProps" />
      </div>

      <div class="mt-3 grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="min-w-0">
          <video
            v-if="data.lesson.video_url"
            :key="`${data.lesson.id}-${videoReloadKey}`"
            ref="videoEl"
            :src="data.lesson.video_url"
            controls
            playsinline
            preload="metadata"
            class="aspect-video w-full rounded-[10px] bg-surface"
            @loadedmetadata="onLoadedMetadata"
            @timeupdate="onTimeUpdate"
            @pause="onPause"
            @ended="onEnded"
            @error="onVideoError"
          >
            <track
              v-for="(caption, index) in data.captions"
              :key="caption.url"
              kind="captions"
              :src="caption.url"
              :srclang="caption.srclang"
              :label="caption.label"
              :default="index === 0"
            />
            Your browser cannot play this video.
          </video>
          <div
            v-else
            class="surface-panel flex aspect-video w-full items-center justify-center p-6 text-center text-muted"
          >
            This lesson has no video.
          </div>
          <div v-if="videoError" class="mt-3 flex flex-wrap items-center gap-3" role="alert">
            <p class="text-[14px] text-danger">{{ videoError }}</p>
            <button type="button" class="btn btn-secondary" :disabled="videoReloading" @click="refreshVideo">
              {{ videoReloading ? 'Reloading…' : 'Reload video' }}
            </button>
          </div>

          <p class="mt-5 text-[14px] font-semibold text-muted">{{ data.lesson.module_title }}</p>
          <p v-if="data.lesson.is_preview && !data.enrolled" class="text-[14px] font-semibold text-primary">
            Free preview lesson
          </p>
          <h1 class="mt-1 font-display text-[28px] font-semibold leading-[1.15] text-text">{{ data.lesson.title }}</h1>
          <p class="mt-2 max-w-[70ch] text-muted">{{ data.lesson.summary }}</p>

          <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[14px] text-muted">
            <span class="flex items-center gap-1.5">
              <Play :size="14" aria-hidden="true" />
              {{ formatDuration(data.lesson.duration_seconds) }}
            </span>
            <span
              v-if="data.enrolled && data.progress.completed"
              class="flex items-center gap-1.5 font-semibold text-primary"
            >
              <Check :size="16" aria-hidden="true" />
              Completed
            </span>
          </div>

          <!-- Buyer downloads -->
          <section v-if="data.files && data.files.length" class="mt-6" aria-labelledby="files-heading">
            <h2 id="files-heading" class="font-display text-[18px] font-semibold text-text">Downloads for this lesson</h2>
            <ul class="mt-3 flex flex-wrap gap-3">
              <li v-for="file in data.files" :key="file.id">
                <button
                  type="button"
                  class="btn btn-secondary"
                  :disabled="downloadingId === file.id"
                  @click="downloadFile(file)"
                >
                  <Download :size="18" aria-hidden="true" />
                  {{ downloadingId === file.id ? 'Downloading…' : file.title }}
                </button>
              </li>
            </ul>
            <p v-if="downloadError" role="alert" class="mt-2 text-[14px] text-danger">{{ downloadError }}</p>
          </section>

          <!-- Guest or non-owner viewing a free preview -->
          <div v-if="!data.enrolled" class="surface-panel mt-6 p-5">
            <p class="font-display text-[18px] font-semibold text-text">This is a free preview lesson.</p>
            <p class="mt-1 max-w-[60ch] text-muted">
              Buy {{ data.course.title }} for {{ price }} to open every lesson and keep your progress.
            </p>
            <div class="mt-4 flex flex-wrap gap-3">
              <RouterLink :to="{ name: 'course', params: { slug: courseSlug } }" class="btn btn-primary">
                View course and price
              </RouterLink>
              <RouterLink
                v-if="!auth.isLoggedIn.value"
                :to="{ name: 'login', query: { next: route.fullPath } }"
                class="btn btn-secondary"
              >
                Sign in
              </RouterLink>
            </div>
          </div>

          <nav aria-label="Lesson navigation" class="mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-6">
            <RouterLink
              v-if="data.prev_lesson"
              :to="{ name: 'lesson', params: { slug: courseSlug, lessonId: data.prev_lesson.id } }"
              class="btn btn-secondary"
            >
              <ArrowLeft :size="18" aria-hidden="true" />
              Previous lesson
            </RouterLink>
            <span v-else></span>

            <div class="flex flex-wrap items-center gap-3">
              <RouterLink
                v-if="data.next_lesson"
                :to="{ name: 'lesson', params: { slug: courseSlug, lessonId: data.next_lesson.id } }"
                class="btn btn-primary"
              >
                Next lesson
                <ArrowRight :size="18" aria-hidden="true" />
              </RouterLink>
              <RouterLink
                v-if="!data.enrolled"
                :to="{ name: 'course', params: { slug: courseSlug } }"
                class="btn btn-secondary"
              >
                Get the full course
              </RouterLink>
              <RouterLink
                v-else-if="!data.next_lesson"
                :to="{ name: 'learning' }"
                class="btn btn-secondary"
              >
                Back to My learning
              </RouterLink>
            </div>
          </nav>
        </div>

        <aside class="hidden self-start lg:sticky lg:top-6 lg:block" aria-label="Lessons">
          <LessonSidebar v-bind="sidebarProps" />
        </aside>
      </div>
    </div>
  </div>
</template>
