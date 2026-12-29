import catalogue from './catalogue.json'
import { ApiError, getToken } from '../lib/api'

const STORAGE_KEY = 'klas_mock_db_v1'
const DEMO_EMAIL = 'demo@example.com'
const DEMO_PASSWORD = 'learn1234'

const { courses, modules, lessons, files } = catalogue

let memoryDb = null

function nextStamp(db) {
  db.lastStamp = Math.max(Date.now(), (db.lastStamp || 0) + 1)
  return db.lastStamp
}

function initialDb() {
  const now = Date.now()
  const demoCourse = courses.find((c) => c.slug === 'bookkeeping-for-small-shops') || courses[0]
  const courseLessons = lessonsForCourse(demoCourse.id)
  const reference = 'KL-DEMO' + String(now).slice(-6)
  const first = courseLessons[0]
  const second = courseLessons[1]
  const db = {
    users: [{ id: 1, name: 'Demo learner', email: DEMO_EMAIL, password: DEMO_PASSWORD }],
    tokens: {},
    orders: [
      {
        reference,
        user_id: 1,
        course_id: demoCourse.id,
        amount_pesewas: demoCourse.price_pesewas,
        currency: demoCourse.currency,
        status: 'paid',
        payment_method: 'mobile_money',
        created_at: now - 86400000,
        paid_at: now - 86400000,
        settle_after: 0,
      },
    ],
    enrollments: [
      {
        id: 1,
        user_id: 1,
        course_id: demoCourse.id,
        reference,
        created_at: now - 86400000,
        revoked_at: null,
      },
    ],
    progress: {},
    lastStamp: now,
  }
  if (first) {
    db.progress[`1:${first.id}`] = {
      position_seconds: Math.min(20, first.duration_seconds),
      completed: true,
      updated_at: now - 120000,
    }
  }
  if (second) {
    db.progress[`1:${second.id}`] = {
      position_seconds: Math.min(12, second.duration_seconds),
      completed: false,
      updated_at: now - 60000,
    }
  }
  return db
}

function isValidDb(value) {
  return (
    value &&
    typeof value === 'object' &&
    Array.isArray(value.users) &&
    value.tokens &&
    typeof value.tokens === 'object' &&
    Array.isArray(value.orders) &&
    Array.isArray(value.enrollments) &&
    value.progress &&
    typeof value.progress === 'object'
  )
}

function loadDb() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    if (raw) {
      const parsed = JSON.parse(raw)
      if (isValidDb(parsed)) return parsed
    }
    const fresh = initialDb()
    localStorage.setItem(STORAGE_KEY, JSON.stringify(fresh))
    return fresh
  } catch {
    if (!memoryDb) memoryDb = initialDb()
    return memoryDb
  }
}

function persist(db) {
  memoryDb = db
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(db))
  } catch {
  }
}

export function resetMockData() {
  memoryDb = initialDb()
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(memoryDb))
  } catch {
  }
}

function fail(status, code, message) {
  throw new ApiError(code, message, status)
}

function delay(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

function makeToken() {
  const bytes = new Uint8Array(24)
  crypto.getRandomValues(bytes)
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
}

function makeReference() {
  const bytes = new Uint8Array(6)
  crypto.getRandomValues(bytes)
  return 'KL-' + Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('').toUpperCase()
}

function publicUser(user) {
  return { id: user.id, name: user.name, email: user.email }
}

function currentUser(db, auth) {
  if (auth === false) return null
  const token = getToken()
  const userId = token ? db.tokens[token] : null
  if (!userId) return null
  return db.users.find((u) => u.id === userId) || null
}

function requireUser(db, auth) {
  const user = currentUser(db, auth)
  if (!user) fail(401, 'unauthenticated', 'Sign in to continue.')
  return user
}

function findCourseBySlug(slug) {
  return courses.find((c) => c.slug === slug) || null
}

function lessonsForCourse(courseId) {
  return lessons.filter((l) => l.course_id === courseId).sort((a, b) => a.position - b.position || a.id - b.id)
}

function moduleById(id) {
  return modules.find((m) => m.id === id) || null
}

function courseCard(course) {
  const list = lessonsForCourse(course.id)
  const preview = list.find((l) => l.is_preview)
  return {
    id: course.id,
    slug: course.slug,
    title: course.title,
    subtitle: course.subtitle,
    category: course.category,
    cover_path: course.cover_path,
    price_pesewas: course.price_pesewas,
    currency: course.currency,
    instructor_name: course.instructor_name,
    lesson_count: list.length,
    total_duration_seconds: list.reduce((sum, l) => sum + l.duration_seconds, 0),
    preview_lesson_id: preview ? preview.id : null,
  }
}

function curriculumFor(courseId, progressMap = null) {
  const courseModules = modules.filter((m) => m.course_id === courseId).sort((a, b) => a.position - b.position || a.id - b.id)
  const list = lessonsForCourse(courseId)
  return courseModules.map((m) => ({
    id: m.id,
    title: m.title,
    lessons: list
      .filter((l) => l.module_id === m.id)
      .map((l) => {
        const item = {
          id: l.id,
          title: l.title,
          summary: l.summary,
          duration_seconds: l.duration_seconds,
          is_preview: l.is_preview,
          position: l.position,
        }
        if (progressMap) {
          const p = progressMap[l.id]
          item.position_seconds = p ? p.position_seconds : 0
          item.completed = p ? Boolean(p.completed) : false
        }
        return item
      }),
  }))
}

function progressKey(userId, lessonId) {
  return `${userId}:${lessonId}`
}

function progressForCourse(db, userId, courseId) {
  const map = {}
  for (const l of lessonsForCourse(courseId)) {
    const p = db.progress[progressKey(userId, l.id)]
    if (p) map[l.id] = p
  }
  return map
}

function lastTouched(db, userId, courseId) {
  let last = null
  for (const l of lessonsForCourse(courseId)) {
    const p = db.progress[progressKey(userId, l.id)]
    if (p && (!last || p.updated_at > last.updated_at)) {
      last = { lesson_id: l.id, position_seconds: p.position_seconds, completed: p.completed, updated_at: p.updated_at }
    }
  }
  return last
}

function continueLesson(courseId, last) {
  const list = lessonsForCourse(courseId)
  if (list.length === 0) return null
  if (!last) return list[0]
  const index = list.findIndex((l) => l.id === last.lesson_id)
  if (index === -1) return list[0]
  if (last.completed) return list[index + 1] || list[index]
  return list[index]
}

function activeEnrollment(db, userId, courseId) {
  return db.enrollments.find((e) => e.user_id === userId && e.course_id === courseId && e.revoked_at === null) || null
}

function grantEnrollment(db, userId, courseId, reference) {
  const existing = db.enrollments.find((e) => e.user_id === userId && e.course_id === courseId)
  if (existing) {
    existing.revoked_at = null
    existing.reference = reference
    existing.created_at = Date.now()
    return existing
  }
  const row = {
    id: db.enrollments.reduce((max, e) => Math.max(max, e.id || 0), 0) + 1,
    user_id: userId,
    course_id: courseId,
    reference,
    created_at: Date.now(),
    revoked_at: null,
  }
  db.enrollments.push(row)
  return row
}

function maybeSettleOrder(db, order) {
  if (order.status !== 'pending' || !order.settle_after || Date.now() < order.settle_after) return false
  order.status = 'paid'
  order.paid_at = Date.now()
  order.settle_after = 0
  grantEnrollment(db, order.user_id, order.course_id, order.reference)
  persist(db)
  return true
}

function orderPayload(order) {
  const course = courses.find((c) => c.id === order.course_id) || null
  return {
    reference: order.reference,
    status: order.status,
    amount_pesewas: order.amount_pesewas,
    currency: order.currency,
    course: course ? { slug: course.slug, title: course.title } : null,
  }
}

function mediaPayload(lesson, enrolled) {
  const related = files.filter((f) => f.lesson_id === lesson.id).sort((a, b) => a.position - b.position || a.id - b.id)
  const captions = []
  const downloads = []
  for (const f of related) {
    if (f.kind === 'captions') {
      captions.push({ url: `/media/${encodeURIComponent(f.file_name)}`, label: f.title, srclang: f.srclang })
    } else if (enrolled) {
      downloads.push({
        id: f.id,
        title: f.title,
        url: `/media/${encodeURIComponent(f.file_name)}`,
        file_name: f.file_name,
      })
    }
  }
  return { video_url: lesson.video_url || '', captions, files: downloads }
}

function lessonSummary(item) {
  return { id: item.id, title: item.title, is_preview: item.is_preview }
}

function handleRoute(db, method, url, body, auth) {
  const path = url.pathname.replace(/\/+$/, '') || '/'
  const segments = path.split('/').filter(Boolean).map((part) => decodeURIComponent(part))

  if (method === 'POST' && path === '/api/auth/register') {
    const name = String(body?.name ?? '').trim()
    const email = String(body?.email ?? '').trim().toLowerCase()
    const password = String(body?.password ?? '')
    if (name === '') fail(422, 'invalid_name', 'Enter your name.')
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) fail(422, 'invalid_email', 'Enter a valid email address.')
    if (password.length < 8) fail(422, 'weak_password', 'Use at least 8 characters for your password.')
    if (db.users.some((u) => u.email.toLowerCase() === email)) {
      fail(409, 'email_taken', 'An account with this email already exists. Sign in instead.')
    }
    const user = {
      id: db.users.reduce((max, u) => Math.max(max, u.id), 0) + 1,
      name,
      email: String(body?.email ?? '').trim(),
      password,
    }
    const token = makeToken()
    db.users.push(user)
    db.tokens[token] = user.id
    persist(db)
    return { token, user: publicUser(user) }
  }

  if (method === 'POST' && path === '/api/auth/login') {
    const email = String(body?.email ?? '').trim().toLowerCase()
    const password = String(body?.password ?? '')
    const user = db.users.find((u) => u.email.toLowerCase() === email)
    if (!user || user.password !== password) {
      fail(401, 'invalid_credentials', 'Email or password is not correct. Try again.')
    }
    const token = makeToken()
    db.tokens[token] = user.id
    persist(db)
    return { token, user: publicUser(user) }
  }

  if (method === 'POST' && path === '/api/auth/logout') {
    const token = getToken()
    if (token && db.tokens[token]) {
      delete db.tokens[token]
      persist(db)
    }
    return { ok: true }
  }

  if (method === 'GET' && path === '/api/auth/me') {
    return { user: publicUser(requireUser(db, auth)) }
  }

  if (method === 'GET' && path === '/api/courses') {
    const q = (url.searchParams.get('q') || '').toLowerCase()
    const category = url.searchParams.get('category') || ''
    const list = courses.filter((c) => {
      if (category && c.category.toLowerCase() !== category.toLowerCase()) return false
      if (!q) return true
      return `${c.title} ${c.subtitle} ${c.instructor_name} ${c.description}`.toLowerCase().includes(q)
    })
    const categories = [...new Set(courses.map((c) => c.category).filter(Boolean))].sort()
    return { courses: list.map(courseCard), categories }
  }

  if (method === 'GET' && path === '/api/categories') {
    return { categories: [...new Set(courses.map((c) => c.category).filter(Boolean))].sort() }
  }

  if (method === 'GET' && path === '/api/me/learning') {
    const user = requireUser(db, auth)
    const items = []
    for (const enrollment of db.enrollments) {
      if (enrollment.user_id !== user.id || enrollment.revoked_at !== null) continue
      const course = courses.find((c) => c.id === enrollment.course_id)
      if (!course) continue
      const list = lessonsForCourse(course.id)
      const progressMap = progressForCourse(db, user.id, course.id)
      const completedCount = list.filter((l) => progressMap[l.id]?.completed).length
      const last = lastTouched(db, user.id, course.id)
      const next = continueLesson(course.id, last)
      items.push({
        course: courseCard(course),
        total_lessons: list.length,
        completed_lessons: completedCount,
        continue_lesson: next ? { id: next.id, title: next.title } : null,
        continue_position_seconds: next && progressMap[next.id] ? progressMap[next.id].position_seconds : 0,
        _sort: last ? last.updated_at : enrollment.created_at,
      })
    }
    items.sort((a, b) => b._sort - a._sort || b.course.id - a.course.id)
    return {
      courses: items.map(({ _sort, ...item }) => item),
    }
  }

  if (method === 'GET' && segments[0] === 'api' && segments[1] === 'me' && segments[2] === 'courses' && segments.length === 4) {
    const user = requireUser(db, auth)
    const course = findCourseBySlug(segments[3])
    if (!course) fail(404, 'course_not_found', 'This course does not exist.')
    if (!activeEnrollment(db, user.id, course.id)) fail(403, 'not_enrolled', 'You do not own this course yet.')
    const list = lessonsForCourse(course.id)
    const progressMap = progressForCourse(db, user.id, course.id)
    const completedCount = list.filter((l) => progressMap[l.id]?.completed).length
    const next = continueLesson(course.id, lastTouched(db, user.id, course.id))
    return {
      course: courseCard(course),
      curriculum: curriculumFor(course.id, progressMap),
      total_lessons: list.length,
      completed_lessons: completedCount,
      continue_lesson: next ? { id: next.id, title: next.title } : null,
    }
  }

  if (segments[0] === 'api' && segments[1] === 'courses' && segments.length === 3 && method === 'GET') {
    const course = findCourseBySlug(segments[2])
    if (!course) fail(404, 'course_not_found', 'This course does not exist.')
    const user = currentUser(db, auth)
    const owned = user ? Boolean(activeEnrollment(db, user.id, course.id)) : false
    return {
      course: {
        ...courseCard(course),
        description: course.description,
        instructor_bio: course.instructor_bio,
        outcomes: course.outcomes,
        requirements: course.requirements,
        curriculum: curriculumFor(course.id),
        owned,
      },
    }
  }

  if (segments[0] === 'api' && segments[1] === 'lessons' && segments.length === 3 && method === 'GET') {
    const lessonId = Number(segments[2])
    const lesson = lessons.find((l) => l.id === lessonId)
    if (!lesson) fail(404, 'lesson_not_found', 'This lesson does not exist.')
    const course = courses.find((c) => c.id === lesson.course_id)
    const user = currentUser(db, auth)
    const enrolled = user ? Boolean(activeEnrollment(db, user.id, course.id)) : false
    if (!lesson.is_preview && !enrolled) fail(403, 'not_enrolled', 'You do not own this course yet.')

    const list = lessonsForCourse(course.id)
    const index = list.findIndex((l) => l.id === lesson.id)
    let prev = index > 0 ? list[index - 1] : null
    let next = index >= 0 && index < list.length - 1 ? list[index + 1] : null
    if (!enrolled) {
      if (prev && !prev.is_preview) prev = null
      if (next && !next.is_preview) next = null
    }
    const media = mediaPayload(lesson, enrolled)
    const saved = enrolled ? db.progress[progressKey(user.id, lesson.id)] : null
    const moduleRow = moduleById(lesson.module_id)
    return {
      lesson: {
        id: lesson.id,
        title: lesson.title,
        summary: lesson.summary,
        module_title: moduleRow ? moduleRow.title : '',
        duration_seconds: lesson.duration_seconds,
        is_preview: lesson.is_preview,
        video_url: media.video_url,
      },
      course: {
        slug: course.slug,
        title: course.title,
        price_pesewas: course.price_pesewas,
        currency: course.currency,
      },
      prev_lesson: prev ? lessonSummary(prev) : null,
      next_lesson: next ? lessonSummary(next) : null,
      captions: media.captions,
      files: media.files,
      progress: saved
        ? { position_seconds: saved.position_seconds, completed: Boolean(saved.completed) }
        : { position_seconds: 0, completed: false },
      enrolled,
    }
  }

  if (segments[0] === 'api' && segments[1] === 'lessons' && segments[3] === 'media' && segments.length === 4 && method === 'POST') {
    const lesson = lessons.find((l) => l.id === Number(segments[2]))
    if (!lesson) fail(404, 'lesson_not_found', 'This lesson does not exist.')
    const user = currentUser(db, auth)
    const enrolled = user ? Boolean(activeEnrollment(db, user.id, lesson.course_id)) : false
    if (!lesson.is_preview && !enrolled) fail(403, 'not_enrolled', 'You do not own this course yet.')
    return mediaPayload(lesson, enrolled)
  }

  if (segments[0] === 'api' && segments[1] === 'progress' && segments.length === 3 && method === 'PUT') {
    const user = requireUser(db, auth)
    const lesson = lessons.find((l) => l.id === Number(segments[2]))
    if (!lesson) fail(404, 'lesson_not_found', 'This lesson does not exist.')
    if (!activeEnrollment(db, user.id, lesson.course_id)) fail(403, 'not_enrolled', 'You do not own this course yet.')
    const key = progressKey(user.id, lesson.id)
    const existing = db.progress[key]
    const positionSeconds = Math.max(
      0,
      Math.min(Math.floor(Number(body?.position_seconds ?? 0)) || 0, lesson.duration_seconds)
    )
    const completed =
      body?.completed === undefined || body?.completed === null ? Boolean(existing?.completed) : Boolean(body.completed)
    const record = { position_seconds: positionSeconds, completed, updated_at: nextStamp(db) }
    db.progress[key] = record
    persist(db)
    return { position_seconds: record.position_seconds, completed: record.completed }
  }

  if (method === 'POST' && path === '/api/orders') {
    const user = requireUser(db, auth)
    const paymentMethod = String(body?.payment_method || 'card')
    if (paymentMethod !== 'card' && paymentMethod !== 'mobile_money') {
      fail(422, 'invalid_payment_method', 'Choose card or mobile money to pay.')
    }
    const course = findCourseBySlug(String(body?.course_slug || ''))
    if (!course) fail(404, 'course_not_found', 'This course does not exist.')
    if (activeEnrollment(db, user.id, course.id)) {
      fail(409, 'already_owned', 'You already own this course. Go to My learning to start it.')
    }
    const reference = makeReference()
    const order = {
      reference,
      user_id: user.id,
      course_id: course.id,
      amount_pesewas: course.price_pesewas,
      currency: course.currency,
      status: 'pending',
      payment_method: paymentMethod,
      created_at: Date.now(),
      paid_at: 0,
      settle_after: 0,
    }
    db.orders.push(order)
    persist(db)
    return {
      reference: order.reference,
      status: order.status,
      mode: 'test',
      authorization_url: '',
      payment_method: order.payment_method,
    }
  }

  if (segments[0] === 'api' && segments[1] === 'orders' && segments.length === 3 && method === 'GET') {
    const user = requireUser(db, auth)
    const order = db.orders.find((o) => o.reference === segments[2] && o.user_id === user.id)
    if (!order) fail(404, 'order_not_found', 'This order does not exist.')
    maybeSettleOrder(db, order)
    return { order: orderPayload(order) }
  }

  if (segments[0] === 'api' && segments[1] === 'orders' && segments[3] === 'test-confirm' && segments.length === 4 && method === 'POST') {
    const user = requireUser(db, auth)
    const order = db.orders.find((o) => o.reference === segments[2] && o.user_id === user.id)
    if (!order) fail(404, 'order_not_found', 'This order does not exist.')
    if (order.status === 'pending' && !order.settle_after) {
      order.settle_after = Date.now() + 2000
      persist(db)
    }
    return { order: orderPayload(order) }
  }

  fail(404, 'not_found', 'This page or resource could not be found.')
}

export async function mockRequest(path, { method = 'GET', body, auth = true, keepalive = false } = {}) {
  const db = loadDb()
  const url = new URL(path, window.location.origin)
  const result = handleRoute(db, method.toUpperCase(), url, body, auth)
  if (keepalive) return result
  await delay(120 + Math.floor(Math.random() * 120))
  return result
}
