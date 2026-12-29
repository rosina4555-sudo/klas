import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from './stores/auth'

const routes = [
  { path: '/', name: 'home', component: () => import('./views/HomeView.vue'), meta: { title: 'Courses' } },
  {
    path: '/courses/:slug',
    name: 'course',
    component: () => import('./views/CourseView.vue'),
    meta: { title: 'Course' },
  },
  {
    path: '/checkout/:slug',
    name: 'checkout',
    component: () => import('./views/CheckoutView.vue'),
    meta: { requiresAuth: true, title: 'Checkout' },
  },
  {
    path: '/payment/confirm',
    name: 'payment-confirm',
    component: () => import('./views/PaymentReturnView.vue'),
    meta: { requiresAuth: true, title: 'Confirming payment' },
  },
  {
    path: '/login',
    name: 'login',
    component: () => import('./views/LoginView.vue'),
    meta: { title: 'Sign in' },
  },
  {
    path: '/register',
    name: 'register',
    component: () => import('./views/RegisterView.vue'),
    meta: { title: 'Create account' },
  },
  {
    path: '/learn',
    name: 'learning',
    component: () => import('./views/MyLearningView.vue'),
    meta: { requiresAuth: true, title: 'My learning' },
  },
  {
    path: '/learn/:slug/:lessonId?',
    name: 'lesson',
    component: () => import('./views/LessonView.vue'),
    meta: { title: 'Lesson' },
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('./views/NotFoundView.vue'),
    meta: { title: 'Page not found' },
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior(to, from, savedPosition) {
    if (savedPosition) return savedPosition
    return { top: 0 }
  },
})

router.beforeEach(async (to) => {
  const auth = useAuth()
  await auth.init()
  if (to.meta.requiresAuth && !auth.isLoggedIn.value) {
    return { name: 'login', query: { next: to.fullPath } }
  }
  if ((to.name === 'login' || to.name === 'register') && auth.isLoggedIn.value) {
    return { name: 'learning' }
  }
  return true
})

router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} · Klas` : 'Klas · Courses'
})

export default router
